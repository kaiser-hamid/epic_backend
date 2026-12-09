<?php

namespace Modules\Shared\Notification\Services;

use DateTimeZone;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Notification\Contracts\ErrorAlertSender;
use Modules\Shared\Notification\Data\ErrorAlert;
use Modules\Shared\Notification\Exceptions\ErrorAlertNotSent;
use Modules\Shared\Notification\Jobs\SendErrorAlert;
use Modules\Shared\Support\Exceptions\DomainException;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Throwable;

/**
 * The `slack_alerts` log channel: every log record at `error` or above becomes a Slack alert (`SendErrorAlert`),
 * reported exceptions and explicit `$logger->error()` calls alike.
 *
 * - Business refusals are not alerted: a `DomainException` below 500 (reprint reason, mismatched collection
 *   items…) or a validation error. A domain exception of 500 or more (a provider down) is.
 * - The same error (level, message, exception class and place) is alerted at most once per `dedupe_minutes`;
 *   the next alert of it counts the ones held back.
 * - Context keys that may hold personal or secret data (phone, name, token…) are hidden before leaving the app.
 * - When the queue (Redis) cannot take the job, the alert is posted at once instead: an outage is the alert that
 *   matters most. An alert never throws into the code that logged the error, and nothing logged while alerting
 *   is alerted, so Slack trouble cannot loop.
 */
final class ErrorAlertHandler extends AbstractProcessingHandler
{
    /**
     * Context keys containing any of these words are hidden.
     *
     * @var list<string>
     */
    private const array HIDDEN_KEYS = ['phone', 'mobile', 'password', 'token', 'secret', 'key', 'authorization', 'cookie', 'otp', 'name'];

    private const int MAX_TRACE_FRAMES = 8;

    private const int MAX_CONTEXT_CHARS = 2000;

    private const string CACHE_PREFIX = 'error-alert:';

    private bool $alerting = false;

    public function __construct(
        private readonly Dispatcher $bus,
        private readonly ErrorAlertSender $sender,
        private readonly Cache $cache,
        private readonly Application $app,
        private readonly string $appName,
        private readonly int $dedupeMinutes,
    ) {
        parent::__construct(Level::Error);
    }

    protected function write(LogRecord $record): void
    {
        if ($this->alerting || ! $this->isAlerted($record)) {
            return;
        }

        $this->alerting = true;

        try {
            $fingerprint = $this->fingerprint($record);

            if ($this->isRepeat($fingerprint)) {
                return;
            }

            $this->deliver($this->alert($record, $this->repeatsHeldBack($fingerprint)));
        } catch (Throwable) {
            // An alert must never break the request or job that logged the error.
        } finally {
            $this->alerting = false;
        }
    }

    private function isAlerted(LogRecord $record): bool
    {
        $exception = $record->context['exception'] ?? null;

        return ! $exception instanceof ErrorAlertNotSent
            && ! $exception instanceof ValidationException
            && ! ($exception instanceof DomainException && $exception->status() < 500);
    }

    private function fingerprint(LogRecord $record): string
    {
        $exception = $this->exception($record);

        return sha1(implode('|', [
            $record->level->getName(),
            $record->message,
            $exception === null ? '' : $exception::class.'@'.$exception->getFile().':'.$exception->getLine(),
        ]));
    }

    /**
     * Seen within the window: counted, not alerted. Without the cache (Redis down) every error is alerted.
     */
    private function isRepeat(string $fingerprint): bool
    {
        try {
            if ($this->cache->add(self::CACHE_PREFIX.$fingerprint, true, now()->addMinutes($this->dedupeMinutes))) {
                return false;
            }

            $this->cache->increment(self::CACHE_PREFIX.$fingerprint.':repeats');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function repeatsHeldBack(string $fingerprint): int
    {
        try {
            return (int) $this->cache->pull(self::CACHE_PREFIX.$fingerprint.':repeats', 0);
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @throws ErrorAlertNotSent
     */
    private function deliver(ErrorAlert $alert): void
    {
        try {
            $this->bus->dispatch(new SendErrorAlert($alert));
        } catch (Throwable) {
            $this->sender->send($alert);
        }
    }

    private function alert(LogRecord $record, int $repeats): ErrorAlert
    {
        $exception = $this->exception($record);
        $userId = $record->context['userId'] ?? null;
        $context = array_diff_key($record->context, array_flip(['exception', 'userId']));

        return new ErrorAlert(
            app: $this->appName,
            environment: $this->app->environment(),
            level: $record->level->getName(),
            message: $record->message,
            exceptionClass: $exception === null ? null : $exception::class,
            location: $exception === null ? null : $this->path($exception->getFile()).':'.$exception->getLine(),
            trace: $exception === null ? [] : $this->trace($exception),
            origin: $this->origin(),
            userId: is_int($userId) ? $userId : null,
            context: $context === [] ? null : mb_strimwidth(
                (string) json_encode($this->hide($context), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
                0,
                self::MAX_CONTEXT_CHARS,
                '…',
            ),
            occurredAt: $record->datetime->setTimezone(new DateTimeZone('Asia/Dhaka'))->format('Y-m-d H:i:s'),
            repeats: $repeats,
        );
    }

    private function exception(LogRecord $record): ?Throwable
    {
        $exception = $record->context['exception'] ?? null;

        return $exception instanceof Throwable ? $exception : null;
    }

    /**
     * The first frames in the app's own code (not `vendor/`), or the first frames at all when there are none.
     *
     * @return list<string>
     */
    private function trace(Throwable $exception): array
    {
        $frames = array_map(fn (array $frame): array => [
            'file' => isset($frame['file']) ? $this->path($frame['file']) : null,
            'text' => (isset($frame['file']) ? $this->path($frame['file']).':'.($frame['line'] ?? '?').' ' : '')
                .($frame['class'] ?? '').($frame['type'] ?? '').$frame['function'].'()',
        ], $exception->getTrace());

        $own = array_filter($frames, fn (array $frame): bool => $frame['file'] !== null && ! str_starts_with($frame['file'], 'vendor/'));

        return array_column(array_slice($own === [] ? $frames : array_values($own), 0, self::MAX_TRACE_FRAMES), 'text');
    }

    /**
     * `POST /api/billing/invoices` during a request (the path only: query strings may carry personal data), or the
     * artisan command (`queue:work`, `schedule:run`…) in the console.
     */
    private function origin(): ?string
    {
        if ($this->app->runningInConsole()) {
            $command = array_slice((array) ($_SERVER['argv'] ?? []), 1, 2);

            return $command === [] ? null : 'artisan '.implode(' ', $command);
        }

        $request = $this->app->bound('request') ? $this->app->make('request') : null;

        return $request instanceof Request ? $request->method().' '.$request->getPathInfo() : null;
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private function hide(array $values): array
    {
        $hidden = [];

        foreach ($values as $key => $value) {
            $hidden[$key] = match (true) {
                is_string($key) && $this->isHiddenKey($key) => '[hidden]',
                is_array($value) => $this->hide($value),
                is_object($value) => '['.$value::class.']',
                default => $value,
            };
        }

        return $hidden;
    }

    private function isHiddenKey(string $key): bool
    {
        $key = mb_strtolower($key);

        foreach (self::HIDDEN_KEYS as $word) {
            if (str_contains($key, $word)) {
                return true;
            }
        }

        return false;
    }

    private function path(string $file): string
    {
        $base = str_replace('\\', '/', $this->app->basePath()).'/';

        return str_replace($base, '', str_replace('\\', '/', $file));
    }
}
