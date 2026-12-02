<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Generation\GenerationStatus;
use App\Infrastructure\Persistence\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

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
}
