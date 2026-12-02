<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Generation\GenerationStatus;
use App\Domain\Pricing\PricingService;
use App\Infrastructure\Persistence\Generation;
use App\Infrastructure\Pixelforge\Exceptions\PixelforgeError;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Takes a user's request: works out the price range, stores the queued generation
 * and hands it to the queue. If the price list is not available nothing is stored.
 */
class RequestGeneration
{
    public function __construct(
        private readonly GetPricing $getPricing,
        private readonly PricingService $pricing,
    ) {}

    /**
     * @param  list<string>  $referenceImages
     *
     * @throws PixelforgeError
     * @throws InvalidArgumentException
     */
    public function handle(User $user, string $prompt, string $size, string $quality, array $referenceImages): Generation
    {
        $estimate = $this->pricing->estimate($prompt, $size, $quality, count($referenceImages), $this->getPricing->handle());

        $generation = Generation::create([
            'user_id' => $user->id,
            'status' => GenerationStatus::Queued,
            'prompt' => $prompt,
            'size' => $size,
            'quality' => $quality,
            'reference_images' => $referenceImages,
            'estimate_min_nanodollars' => $estimate['price_min']->nanodollars,
            'estimate_max_nanodollars' => $estimate['price_max']->nanodollars,
            // The first job is on its way: the stuck-generation poller waits before sending another.
            'next_submit_at' => now(),
        ]);

        SubmitGeneration::dispatch($generation->id);

        Log::info('Generation requested', ['generation_id' => $generation->id, 'user_id' => $user->id]);

        return $generation;
    }
}
