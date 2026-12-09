<?php

namespace Modules\Shared\Notification\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Str;
use Modules\Shared\Notification\Contracts\ErrorAlertSender;
use Modules\Shared\Notification\Data\ErrorAlert;
use Modules\Shared\Notification\Exceptions\ErrorAlertNotSent;

/**
 * Posts error alerts to a Slack channel as the app's bot (`chat.postMessage` with the Bot User OAuth Token, scope
 * `chat:write`; the bot must be invited to the channel). Slack answers HTTP 200 with `ok: false` and an `error`
 * (`not_in_channel`, `invalid_auth`…) when it refuses a message.
 */
final class SlackErrorAlertSender implements ErrorAlertSender
{
    private const string URL = 'https://slack.com/api/chat.postMessage';

    /**
     * Slack's limit on one section's text.
     */
    private const int MAX_SECTION_CHARS = 2900;

    public function __construct(
        private readonly HttpFactory $http,
        private readonly string $token,
        private readonly string $channel,
        private readonly int $timeout,
    ) {}

    public function send(ErrorAlert $alert): void
    {
        try {
            $response = $this->http
                ->timeout($this->timeout)
                ->withToken($this->token)
                ->acceptJson()
                ->post(self::URL, $this->payload($alert));
        } catch (ConnectionException $exception) {
            throw new ErrorAlertNotSent('Slack is not reachable: '.$exception->getMessage(), previous: $exception);
        }

        if ($response->json('ok') !== true) {
            $reason = $response->json('error');

            throw new ErrorAlertNotSent('Slack refused the alert: '.(is_string($reason) ? $reason : "HTTP {$response->status()}").'.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ErrorAlert $alert): array
    {
        $title = "[{$alert->environment}] {$alert->level}: {$alert->message}";

        $fields = array_filter([
            $alert->exceptionClass === null ? null : "*Exception*\n`{$alert->exceptionClass}`",
            $alert->location === null ? null : "*Where*\n`{$alert->location}`",
            $alert->origin === null ? null : "*Request*\n{$alert->origin}",
            $alert->userId === null ? null : "*User*\n{$alert->userId}",
            "*Time*\n{$alert->occurredAt}",
            $alert->repeats === 0 ? null : "*Repeats*\n{$alert->repeats} more since the last alert",
        ]);

        $blocks = [
            $this->section(":rotating_light: *{$alert->level}* · {$alert->app} · `{$alert->environment}`\n".$alert->message),
            ['type' => 'section', 'fields' => array_map(
                fn (string $field): array => ['type' => 'mrkdwn', 'text' => Str::limit($field, 1900)],
                array_values($fields),
            )],
        ];

        if ($alert->trace !== []) {
            $blocks[] = $this->section("*Trace*\n```".implode("\n", $alert->trace).'```');
        }

        if ($alert->context !== null) {
            $blocks[] = $this->section("*Context*\n```{$alert->context}```");
        }

        return [
            'channel' => $this->channel,
            'text' => Str::limit($title, 300),
            'blocks' => $blocks,
            'unfurl_links' => false,
            'unfurl_media' => false,
        ];
    }

    /**
     * @return array{type: string, text: array{type: string, text: string}}
     */
    private function section(string $text): array
    {
        return ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => Str::limit($text, self::MAX_SECTION_CHARS)]];
    }
}
