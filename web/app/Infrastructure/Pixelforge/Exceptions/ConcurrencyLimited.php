<?php

declare(strict_types=1);

namespace App\Infrastructure\Pixelforge\Exceptions;

/**
 * The provider answered `concurrency_limit_exceeded`. $retryAfter is the seconds to wait, or null without a usable Retry-After.
 */
final class ConcurrencyLimited extends PixelforgeError
{
    public function __construct(
        string $message,
        ?int $status,
        ?string $providerCode,
        public readonly ?int $retryAfter,
    ) {
        parent::__construct($message, $status, $providerCode);
    }
}
