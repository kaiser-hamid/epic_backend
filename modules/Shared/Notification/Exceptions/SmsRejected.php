<?php

namespace Modules\Shared\Notification\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The SMS was refused: an invalid phone number, or a provider refusal (no balance, a bad sender ID, an expired
 * account, blocked content). Trying again does not help. `providerCode` is the provider's own error code, or
 * `INVALID_PHONE` when the number never reached the provider.
 */
final class SmsRejected extends DomainException
{
    public function __construct(public readonly string $providerCode, string $reason)
    {
        parent::__construct($reason);
    }

    public function errorCode(): string
    {
        return 'SMS_REJECTED';
    }

    /**
     * @return array{provider_code: string}
     */
    public function context(): array
    {
        return ['provider_code' => $this->providerCode];
    }
}
