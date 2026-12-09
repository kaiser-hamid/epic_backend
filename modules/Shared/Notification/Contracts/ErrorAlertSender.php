<?php

namespace Modules\Shared\Notification\Contracts;

use Modules\Shared\Notification\Data\ErrorAlert;
use Modules\Shared\Notification\Exceptions\ErrorAlertNotSent;

/**
 * Where error alerts are posted for IT (Slack); faked in tests. Only the `slack_alerts` log channel calls it, through
 * `ErrorAlertHandler` and `SendErrorAlert`.
 */
interface ErrorAlertSender
{
    /**
     * @throws ErrorAlertNotSent
     */
    public function send(ErrorAlert $alert): void;
}
