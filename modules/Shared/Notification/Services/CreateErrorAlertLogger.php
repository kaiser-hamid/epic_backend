<?php

namespace Modules\Shared\Notification\Services;

use Illuminate\Contracts\Config\Repository as Config;
use Monolog\Handler\NullHandler;
use Monolog\Logger;
use Monolog\Processor\PsrLogMessageProcessor;

/**
 * Builds the `slack_alerts` log channel (`driver: custom` in `config/logging.php`). It sends nothing unless
 * `services.slack.alerts` is enabled and has its bot token and channel.
 */
final class CreateErrorAlertLogger
{
    public function __construct(
        private readonly ErrorAlertHandler $handler,
        private readonly Config $config,
    ) {}

    /**
     * @param  array{level?: string}  $channel
     */
    public function __invoke(array $channel): Logger
    {
        $logger = new Logger('slack_alerts');

        if (! $this->isEnabled()) {
            return $logger->pushHandler(new NullHandler);
        }

        $this->handler->setLevel(Logger::toMonologLevel($channel['level'] ?? 'error'));

        return $logger
            ->pushHandler($this->handler)
            ->pushProcessor(new PsrLogMessageProcessor(removeUsedContextFields: true));
    }

    private function isEnabled(): bool
    {
        return $this->config->get('services.slack.alerts.enabled') === true
            && $this->config->get('services.slack.alerts.bot_token') !== ''
            && $this->config->get('services.slack.alerts.channel') !== '';
    }
}
