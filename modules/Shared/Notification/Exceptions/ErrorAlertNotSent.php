<?php

namespace Modules\Shared\Notification\Exceptions;

use RuntimeException;

/**
 * Slack did not take an error alert (no answer, or `ok: false` with its reason). Never itself alerted, so a Slack
 * outage cannot loop.
 */
final class ErrorAlertNotSent extends RuntimeException {}
