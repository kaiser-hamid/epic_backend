<?php

namespace Modules\Shared\Billing\Services;

/**
 * Signs requests to EPRS: lowercase hex HMAC-SHA256, keyed with the shared secret, over
 * `METHOD \n PATH_WITH_QUERY \n TIMESTAMP \n hex(SHA-256(raw body))`. The path has no scheme or host; the body is
 * the exact bytes sent (empty when there is none).
 */
final class EprsRequestSigner
{
    public const string TIMESTAMP_HEADER = 'X-EPRS-Timestamp';

    public const string SIGNATURE_HEADER = 'X-EPRS-Signature';

    public function __construct(#[\SensitiveParameter] private readonly string $secret) {}

    public function sign(string $method, string $pathWithQuery, int $timestamp, string $body): string
    {
        $canonical = implode("\n", [strtoupper($method), $pathWithQuery, (string) $timestamp, hash('sha256', $body)]);

        return hash_hmac('sha256', $canonical, $this->secret);
    }
}
