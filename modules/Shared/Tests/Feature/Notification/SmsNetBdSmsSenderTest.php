<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Modules\Shared\Notification\Contracts\SmsSender;
use Modules\Shared\Notification\Exceptions\SmsProviderUnavailable;
use Modules\Shared\Notification\Exceptions\SmsRejected;

beforeEach(function () {
    config(['services.sms' => [
        'driver' => 'sms_net_bd',
        'sms_net_bd' => ['base_url' => 'https://sms.test', 'api_key' => 'test-key', 'sender_id' => null, 'timeout' => 5],
    ]]);
    Http::preventStrayRequests();
});

it('sends the message as a form to /sendsms, to the number with its 880 country code', function (int|string $success) {
    Http::fake(['sms.test/sendsms' => Http::response(['error' => $success, 'msg' => 'Request successfully submitted', 'data' => ['request_id' => 1234]])]);

    app(SmsSender::class)->send('01712345678', 'আপনার রিপোর্ট প্রস্তুত');

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === 'https://sms.test/sendsms'
        && $request->isForm()
        && $request->data() === ['api_key' => 'test-key', 'msg' => 'আপনার রিপোর্ট প্রস্তুত', 'to' => '8801712345678']);
})->with(['error as a number' => 0, 'error as a string' => '0']);

it('sends the sender ID once one is configured', function () {
    config(['services.sms.sms_net_bd.sender_id' => 'EpicHealth']);
    Http::fake(['sms.test/sendsms' => Http::response(['error' => 0, 'msg' => 'Request successfully submitted', 'data' => ['request_id' => 1234]])]);

    app(SmsSender::class)->send('01712345678', 'Hello');

    Http::assertSent(fn (Request $request): bool => $request['sender_id'] === 'EpicHealth');
});

it('refuses a number that is not a Bangladeshi mobile without calling the provider', function () {
    Http::fake();

    expect(fn () => app(SmsSender::class)->send('+8801712345678', 'Hello'))
        ->toThrow(fn (SmsRejected $rejected) => expect($rejected->providerCode)->toBe('INVALID_PHONE'));

    Http::assertNothingSent();
});

it('rejects the SMS with the provider code when the provider refuses it', function () {
    Http::fake(['sms.test/sendsms' => Http::response(['error' => 417, 'msg' => 'Insufficient balance'])]);

    expect(fn () => app(SmsSender::class)->send('01712345678', 'Hello'))
        ->toThrow(fn (SmsRejected $rejected) => expect($rejected->providerCode)->toBe('417')
            ->and($rejected->getMessage())->toBe('Insufficient balance'));
});

it('reports the provider unavailable when it fails on its side or does not answer', function (Closure $answer) {
    Http::fake(['sms.test/sendsms' => $answer]);

    expect(fn () => app(SmsSender::class)->send('01712345678', 'Hello'))->toThrow(SmsProviderUnavailable::class);
})->with([
    'unknown server error (409)' => fn () => fn () => Http::response(['error' => 409, 'msg' => 'Unknown error occurred on Server end']),
    'HTTP server error' => fn () => fn () => Http::response('Bad Gateway', 502),
    'no connection' => fn () => fn () => Http::failedConnection(),
]);
