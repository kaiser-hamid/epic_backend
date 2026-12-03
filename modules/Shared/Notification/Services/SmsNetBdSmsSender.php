<?php

namespace Modules\Shared\Notification\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use Modules\Shared\Notification\Contracts\SmsSender;
use Modules\Shared\Notification\Data\SmsReceipt;
use Modules\Shared\Notification\Exceptions\SmsProviderUnavailable;
use Modules\Shared\Notification\Exceptions\SmsRejected;
use Modules\Shared\Support\Validation\BangladeshiMobile;
use Psr\Log\LoggerInterface;

/**
 * Sends SMS through sms.net.bd (Alpha SMS): `POST {base_url}/sendsms` with form fields `api_key`, `msg`, `to`, and
 * `sender_id` only when one is approved and configured (otherwise the account's default sender is used).
 *
 * The provider answers `{"error": 0, "msg", "data": {"request_id"}}`; any other `error` is a refusal code. Code 409
 * ("unknown error on server end"), an HTTP server error, or no answer at all becomes `SmsProviderUnavailable`
 * (retried). Every other code (no balance, bad sender ID, expired account, blocked content…) is logged and becomes
 * `SmsRejected`.
 */
final class SmsNetBdSmsSender implements SmsSender
{
    /**
     * Its `services.sms.driver` name, recorded as the SMS log's `provider`.
     */
    public const string PROVIDER = 'sms_net_bd';

    /**
     * sms.net.bd error codes that pass with time.
     */
    private const array TEMPORARY_CODES = [409];

    /**
     * sms.net.bd error codes that need someone to act on the account, not on the message.
     */
    private const array ACCOUNT_CODES = [403, 405, 410, 411, 413, 417];

    public function __construct(
        private readonly HttpFactory $http,
        private readonly LoggerInterface $logger,
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly ?string $senderId,
        private readonly int $timeout,
    ) {}

    public function send(string $phone, string $message): SmsReceipt
    {
        if (preg_match(BangladeshiMobile::PATTERN, $phone) !== 1) {
            throw new SmsRejected('INVALID_PHONE', "Not a Bangladeshi mobile number: {$phone}.");
        }

        $response = $this->post(array_filter([
            'api_key' => $this->apiKey,
            'msg' => $message,
            'to' => '88'.$phone,
            'sender_id' => $this->senderId,
        ], fn (?string $value): bool => $value !== null && $value !== ''));

        $code = $this->errorCode($response);

        if ($code === 0) {
            $requestId = $response->json('data.request_id');

            return new SmsReceipt(self::PROVIDER, is_scalar($requestId) ? (string) $requestId : null);
        }

        if ($code === null || in_array($code, self::TEMPORARY_CODES, true)) {
            throw new SmsProviderUnavailable;
        }

        $reason = is_string($response->json('msg')) ? $response->json('msg') : "Error {$code}";

        $this->logger->error(in_array($code, self::ACCOUNT_CODES, true)
            ? 'sms.net.bd refused an SMS: the SMS account needs attention (balance, sender ID or API key).'
            : 'sms.net.bd refused an SMS.', ['phone' => $phone, 'code' => $code, 'message' => $reason]);

        throw new SmsRejected((string) $code, $reason);
    }

    /**
     * @param  array<string, string>  $fields
     *
     * @throws SmsProviderUnavailable
     */
    private function post(array $fields): Response
    {
        try {
            return $this->http
                ->timeout($this->timeout)
                ->acceptJson()
                ->asForm()
                ->post(rtrim($this->baseUrl, '/').'/sendsms', $fields);
        } catch (ConnectionException) {
            throw new SmsProviderUnavailable;
        }
    }

    /**
     * The provider's `error` code (sent as a number or a numeric string), or null when the answer is not one it
     * would give: an HTTP server error or a body that is not its JSON.
     */
    private function errorCode(Response $response): ?int
    {
        $code = $response->json('error');

        if ($response->serverError() || ! is_numeric($code)) {
            return null;
        }

        return (int) $code;
    }
}
