<?php

declare(strict_types=1);

namespace App\Infrastructure\Pixelforge\Exceptions;

use RuntimeException;

/**
 * Any failure talking to Pixelforge: an error response, an unexpected body or a lost connection.
 *
 * $status is the HTTP status (null when there was no response). $providerCode is the `error.code`
 * of the provider body (a string, so it cannot use Exception::$code, which is an int).
 */
class PixelforgeError extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $status = null,
        public readonly ?string $providerCode = null,
    ) {
        parent::__construct($message);
    }
}
