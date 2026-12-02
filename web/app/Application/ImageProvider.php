<?php

declare(strict_types=1);

namespace App\Application;

use App\Infrastructure\Pixelforge\Exceptions\PixelforgeError;

/**
 * What the application needs from the image provider. Pixelforge is the only implementation.
 */
interface ImageProvider
{
    /**
     * Queue a generation. The same idempotency key with the same parameters returns the same generation.
     *
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     *
     * @throws PixelforgeError
     */
    public function createGeneration(array $parameters, string $idempotencyKey): array;

    /**
     * Read one generation.
     *
     * @return array<string, mixed>
     *
     * @throws PixelforgeError
     */
    public function getGeneration(string $id): array;

    /**
     * Read the public price list.
     *
     * @return array<string, mixed>
     *
     * @throws PixelforgeError
     */
    public function getPricing(): array;
}
