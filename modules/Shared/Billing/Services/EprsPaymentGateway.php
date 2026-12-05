<?php

namespace Modules\Shared\Billing\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use Modules\Shared\Billing\Contracts\PaymentGateway;
use Modules\Shared\Billing\Data\GatewayPayment;
use Modules\Shared\Billing\Data\OnlinePaymentRequest;
use Modules\Shared\Billing\Data\PaymentLine;
use Modules\Shared\Billing\Data\PaymentLink;
use Modules\Shared\Billing\Data\PaymentUpdates;
use Modules\Shared\Billing\Enums\PaymentLinkStatus;
use Modules\Shared\Billing\Exceptions\OnlinePaymentAlreadyReceived;
use Modules\Shared\Billing\Exceptions\OnlinePaymentInProgress;
use Modules\Shared\Billing\Exceptions\PaymentGatewayRejected;
use Modules\Shared\Billing\Exceptions\PaymentGatewayUnavailable;
use Psr\Log\LoggerInterface;

/**
 * The payment gateway through EPRS (`{base_url}/api/v1`). Every request is signed (EprsRequestSigner) over the
 * exact JSON bytes it sends. EPRS never calls LIS back: LIS registers a bill, asks for its status on Refresh, and
 * every minute takes the payments EPRS has not had confirmed, then confirms them.
 *
 * EPRS answers errors as `{"message", "code"}`. Its temporary failures (and no answer at all) become
 * `PaymentGatewayUnavailable`, `PAYMENT_IN_PROGRESS` becomes `OnlinePaymentInProgress`, and every other refusal is
 * logged with EPRS's message and field errors and becomes `PaymentGatewayRejected`.
 */
final class EprsPaymentGateway implements PaymentGateway
{
    /**
     * EPRS error codes that pass with time.
     */
    private const array TEMPORARY_CODES = ['GATEWAY_UNAVAILABLE', 'TOO_MANY_REQUESTS', 'SERVER_ERROR'];

    /**
     * EPRS `payment_status` values of a payment still under way.
     */
    private const array IN_PROGRESS_STATUSES = ['payment_initiated', 'pending'];

    /**
     * EPRS `payment_status` once the gateway confirmed the link paid (final).
     */
    private const string PAID_STATUS = 'paid';

    private const int BATCH_SIZE = 100;

    public function __construct(
        private readonly HttpFactory $http,
        private readonly EprsRequestSigner $signer,
        private readonly LoggerInterface $logger,
        private readonly string $baseUrl,
        private readonly int $timeout,
    ) {}

    public function requestPayment(OnlinePaymentRequest $request): PaymentLink
    {
        $data = $this->data($this->call('POST', '/invoices', $this->registerPayload($request)));

        return new PaymentLink(
            reference: $data['id'],
            url: $data['payment_url'],
            status: PaymentLinkStatus::from($data['link_status']),
        );
    }

    public function verifyPayment(string $invoiceNo): GatewayPayment
    {
        $response = $this->call('POST', '/invoices/'.rawurlencode($invoiceNo).'/verify');

        if ($response->status() === 404 && $response->json('code') === 'INVOICE_NOT_FOUND') {
            return new GatewayPayment(0, null, PaymentLinkStatus::Unregistered);
        }

        $data = $this->data($response);
        $this->reportRefunds($data);

        return $this->gatewayPayment($data);
    }

    public function disablePaymentLink(string $invoiceNo): void
    {
        $response = $this->call('POST', '/invoices/'.rawurlencode($invoiceNo).'/disable-link');

        match ($response->json('code')) {
            'INVOICE_NOT_FOUND' => null,
            'INVOICE_ALREADY_PAID' => throw new OnlinePaymentAlreadyReceived,
            default => $this->data($response),
        };
    }

    public function paymentUpdates(): PaymentUpdates
    {
        $response = $this->call('POST', '/invoices/payment-updates');
        $payments = [];

        foreach ($this->data($response) as $status) {
            $payments[$status['invoice_no']] = $this->gatewayPayment($status);
        }

        return new PaymentUpdates($payments, $response->json('meta.has_more') === true);
    }

    public function confirmPaymentUpdates(array $invoiceNos): void
    {
        foreach (array_chunk(array_values(array_unique($invoiceNos)), self::BATCH_SIZE) as $chunk) {
            $this->data($this->call('POST', '/invoices/payment-updates/confirm', ['invoice_nos' => $chunk]));
        }
    }

    /**
     * Sends one signed request. Error answers are returned for the caller to read; no answer at all is
     * `PaymentGatewayUnavailable`.
     *
     * @param  array<string, mixed>|null  $payload
     *
     * @throws PaymentGatewayUnavailable
     */
    private function call(string $method, string $path, ?array $payload = null): Response
    {
        $url = rtrim($this->baseUrl, '/').'/api/v1'.$path;
        $body = $payload === null ? '' : json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = now()->getTimestamp();

        $request = $this->http
            ->timeout($this->timeout)
            ->acceptJson()
            ->withHeaders([
                EprsRequestSigner::TIMESTAMP_HEADER => (string) $timestamp,
                EprsRequestSigner::SIGNATURE_HEADER => $this->signer->sign($method, $this->pathWithQuery($url), $timestamp, $body),
            ]);

        if ($body !== '') {
            $request = $request->withBody($body, 'application/json');
        }

        try {
            return $request->send($method, $url);
        } catch (ConnectionException) {
            throw new PaymentGatewayUnavailable;
        }
    }

    /**
     * The `data` of a successful answer.
     *
     * @return array<array-key, mixed>
     *
     * @throws PaymentGatewayUnavailable
     * @throws PaymentGatewayRejected
     * @throws OnlinePaymentInProgress
     */
    private function data(Response $response): array
    {
        if ($response->successful() && is_array($response->json('data'))) {
            return $response->json('data');
        }

        $code = $response->json('code');
        $code = is_string($code) ? $code : '';

        if ($code === 'PAYMENT_IN_PROGRESS') {
            throw new OnlinePaymentInProgress;
        }

        if (in_array($code, self::TEMPORARY_CODES, true) || ($code === '' && ($response->serverError() || $response->status() === 429))) {
            throw new PaymentGatewayUnavailable;
        }

        $this->logger->error('EPRS refused a request.', [
            'status' => $response->status(),
            'code' => $code,
            'message' => $response->json('message'),
            'errors' => $response->json('errors'),
        ]);

        throw new PaymentGatewayRejected($code === '' ? 'HTTP_'.$response->status() : $code);
    }

    /**
     * The path EPRS signs: no scheme or host, with the query string if any.
     */
    private function pathWithQuery(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);

        return is_string($query) && $query !== '' ? "{$path}?{$query}" : $path;
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function gatewayPayment(array $status): GatewayPayment
    {
        return new GatewayPayment(
            paidAmount: (int) $status['paid_amount'],
            transactionNo: $status['gateway_trx_id'] ?? null,
            linkStatus: PaymentLinkStatus::from($status['link_status']),
            inProgress: in_array($status['payment_status'], self::IN_PROGRESS_STATUSES, true),
            isPaid: $status['payment_status'] === self::PAID_STATUS,
        );
    }

    /**
     * Money EPRS took that must go back to the patient (a wrong amount, or a second payment of a paid bill) is
     * logged for staff to refund.
     *
     * @param  array<string, mixed>  $status
     */
    private function reportRefunds(array $status): void
    {
        foreach ($status['attempts'] ?? [] as $attempt) {
            if ($attempt['refund_required'] ?? false) {
                $this->logger->warning('EPRS took a payment that must be refunded.', [
                    'invoice_no' => $status['invoice_no'],
                    'reference' => $attempt['reference'],
                    'amount' => $attempt['amount'],
                    'gateway' => $attempt['gateway'],
                    'gateway_trx_id' => $attempt['gateway_trx_id'],
                ]);
            }
        }
    }

    /**
     * The bill as EPRS registers it. Lines are numbered 1..n in the request's order.
     *
     * @return array<string, mixed>
     */
    private function registerPayload(OnlinePaymentRequest $request): array
    {
        return [
            'invoice_no' => $request->invoiceNo,
            'lis_invoice_id' => $request->billingId,
            'billed_at' => $request->billedAt->toIso8601String(),
            'branch_name' => $request->branchName,
            'patient' => [
                'patient_no' => $request->patient->patientNo,
                'name' => $request->patient->name,
                'age_label' => $request->patient->ageLabel,
                'gender' => $request->patient->gender,
                'phone' => $request->patient->phone,
            ],
            'referred_by' => $request->referredBy,
            'items' => array_map(fn (int $index, PaymentLine $line): array => [
                'line_no' => $index + 1,
                'code' => $line->code,
                'name' => $line->name,
                'department_name' => $line->departmentName,
                'rate' => $line->rate,
                'quantity' => $line->quantity,
                'amount' => $line->amount,
                'discount_amount' => $line->discountAmount,
                'net_amount' => $line->netAmount,
            ], array_keys($request->lines), $request->lines),
            'subtotal_amount' => $request->subtotalAmount,
            'discount_amount' => $request->discountAmount,
            'discount_label' => $request->discountLabel,
            'rounding_amount' => $request->roundingAmount,
            'total_amount' => $request->totalAmount,
            'payable_amount' => $request->payableAmount,
            'discount_pending_approval' => $request->discountPendingApproval,
        ];
    }
}
