<?php

declare(strict_types=1);

namespace App\Infrastructure\Pixelforge\Exceptions;

/**
 * The provider answered `validation_failed`. $param is the first invalid parameter name (or null);
 * $errors maps each parameter name to its list of messages.
 */
final class Validation extends PixelforgeError
{
    /**
     * @param  array<mixed>  $errors
     */
    public function __construct(
        string $message,
        ?int $status,
        ?string $providerCode,
        public readonly ?string $param,
        public readonly array $errors,
    ) {
        parent::__construct($message, $status, $providerCode);
    }
}
