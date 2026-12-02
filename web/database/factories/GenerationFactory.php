<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Generation\GenerationStatus;
use App\Infrastructure\Persistence\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Generation>
 */
class GenerationFactory extends Factory
{
    /** @var class-string<Generation> */
    protected $model = Generation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'status' => GenerationStatus::Queued,
            'prompt' => 'A lighthouse at dawn',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'estimate_min_nanodollars' => 1,
            'estimate_max_nanodollars' => 2,
        ];
    }

    /**
     * Accepted by the provider: it has an id and the rates for this generation.
     */
    public function submitted(): static
    {
        return $this->state(fn (): array => [
            'provider_id' => 'gen_'.Str::upper(Str::random(26)),
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
        ]);
    }

    public function processing(): static
    {
        return $this->submitted()->state(fn (): array => [
            'status' => GenerationStatus::Processing,
        ]);
    }

    /**
     * Finished with the docs example usage. Writes no ledger rows.
     */
    public function succeeded(): static
    {
        return $this->submitted()->state(fn (): array => [
            'status' => GenerationStatus::Succeeded,
            'usage' => [
                'input_text_tokens' => 12,
                'input_image_tokens' => 765,
                'output_tokens' => 6450,
                'reasoning_tokens' => 3184,
                'total_tokens' => 10411,
            ],
            'cost_nanodollars' => 305510000,
            'charge_nanodollars' => 381887500,
            'image_url' => 'https://pixelforge.test/images/example.png?signature=abc',
            'image_url_expires_at' => '2026-11-05 14:03:29',
            'completed_at' => '2026-11-04 14:03:29',
        ]);
    }

    /**
     * Failed at the provider. Never billed, no ledger rows.
     */
    public function failed(): static
    {
        return $this->state(fn (): array => [
            'status' => GenerationStatus::Failed,
            'error_code' => 'internal_error',
            'error_message' => 'Something went wrong on our side while generating. You were not charged; please retry.',
            'completed_at' => '2026-11-04 14:03:29',
        ]);
    }
}
