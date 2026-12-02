<?php

declare(strict_types=1);

namespace App\Application;

use Illuminate\Support\Facades\Cache;

/**
 * The provider's price list, cached for 5 minutes so the live estimate does not call
 * /v1/pricing on every keystroke. A provider error is not cached and not caught here.
 */
class GetPricing
{
    public const CACHE_KEY = 'pixelforge.pricing';

    public const CACHE_SECONDS = 300;

    public function __construct(private readonly ImageProvider $provider) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(): array
    {
        /** @var array<string, mixed> */
        return Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn (): array => $this->provider->getPricing());
    }
}
