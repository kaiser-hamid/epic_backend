<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Modules\Shared\Notification\Contracts\ErrorAlertSender;
use Modules\Shared\Notification\Data\ErrorAlert;
use Modules\Shared\Notification\Exceptions\ErrorAlertNotSent;
use Modules\Shared\Notification\Exceptions\SmsProviderUnavailable;
use Modules\Shared\Notification\Jobs\SendErrorAlert;
use Modules\Shared\Printing\Exceptions\ReprintReasonRequired;

beforeEach(function () {
    config(['services.slack.alerts' => [
        'enabled' => true,
        'bot_token' => 'xoxb-test',
        'channel' => '#epic_erp_alert',
        'dedupe_minutes' => 10,
        'timeout' => 5,
    ]]);
    Log::forgetChannel('slack_alerts');
    Http::preventStrayRequests();
});

it('alerts an error once per window, counting the repeats held back, and not a business refusal', function () {
    Queue::fake();
    $alerts = Log::channel('slack_alerts');

    $alerts->error('EPRS refused a request.', ['code' => 'INVOICE_CONFLICT']);
    $alerts->error('EPRS refused a request.', ['code' => 'INVOICE_CONFLICT']);
    $alerts->error('A reason is required to reprint this document.', ['exception' => new ReprintReasonRequired]);
    $alerts->warning('Below the alert level.');

    Queue::assertPushed(SendErrorAlert::class, 1);

    $this->travel(11)->minutes();
    $alerts->error('EPRS refused a request.', ['code' => 'INVOICE_CONFLICT']);

    Queue::assertPushed(SendErrorAlert::class, 2);
    Queue::assertPushed(SendErrorAlert::class, fn (SendErrorAlert $job): bool => $job->alert->repeats === 1);
});

it('alerts a provider outage reported as a domain exception', function () {
    Queue::fake();

    Log::channel('slack_alerts')->error('The SMS provider is not reachable.', ['exception' => new SmsProviderUnavailable]);

    Queue::assertPushed(SendErrorAlert::class, fn (SendErrorAlert $job): bool => $job->alert->exceptionClass === SmsProviderUnavailable::class);
});

it('posts the alert to the Slack channel as the bot, with personal context hidden', function () {
    Http::fake(['slack.com/api/chat.postMessage' => Http::response(['ok' => true])]);

    Log::channel('slack_alerts')->error('sms.net.bd refused an SMS.', ['phone' => '01712345678', 'code' => 417]);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://slack.com/api/chat.postMessage'
        && $request->hasHeader('Authorization', 'Bearer xoxb-test')
        && $request['channel'] === '#epic_erp_alert'
        && str_contains($request->body(), '417')
        && ! str_contains($request->body(), '01712345678'));
});

it('reports Slack refusing the alert', function () {
    Http::fake(['slack.com/api/chat.postMessage' => Http::response(['ok' => false, 'error' => 'not_in_channel'])]);

    $alert = new ErrorAlert('Epic ERP', 'testing', 'ERROR', 'Boom', null, null, [], null, null, null, '2026-12-09 12:00:00');

    expect(fn () => app(ErrorAlertSender::class)->send($alert))
        ->toThrow(ErrorAlertNotSent::class, 'Slack refused the alert: not_in_channel.');
});
