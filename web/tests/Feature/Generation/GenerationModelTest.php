<?php

declare(strict_types=1);

namespace Tests\Feature\Generation;

use App\Domain\Generation\GenerationStatus;
use App\Infrastructure\Persistence\Generation;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class GenerationModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_factory_creates_a_queued_generation_with_a_uuid_id(): void
    {
        $generation = Generation::factory()->create()->fresh();

        $this->assertTrue(Str::isUuid($generation->id));
        $this->assertSame(GenerationStatus::Queued, $generation->status);
        $this->assertSame([], $generation->reference_images);
        $this->assertSame(1, $generation->estimate_min_nanodollars);
        $this->assertSame(2, $generation->estimate_max_nanodollars);
        $this->assertNull($generation->provider_id);
        $this->assertNull($generation->rates);
    }

    public function test_provider_id_is_unique(): void
    {
        Generation::factory()->create(['provider_id' => null]);
        Generation::factory()->create(['provider_id' => null]);
        Generation::factory()->create(['provider_id' => 'gen_abc']);

        $this->expectException(QueryException::class);

        Generation::factory()->create(['provider_id' => 'gen_abc']);
    }
}
