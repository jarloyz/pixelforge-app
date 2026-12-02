<?php

declare(strict_types=1);

namespace Tests\Feature\History;

use App\Application\SubmitGeneration;
use App\Infrastructure\Persistence\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/history')->assertRedirect(route('login'));
    }

    public function test_lists_only_the_users_own_generations_newest_first(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $oldest = Generation::factory()->for($user)->create(['created_at' => '2026-11-01 10:00:00']);
        $newest = Generation::factory()->for($user)->create(['created_at' => '2026-11-03 10:00:00']);
        $middle = Generation::factory()->for($user)->create(['created_at' => '2026-11-02 10:00:00']);
        $foreign = Generation::factory()->for($other)->create(['created_at' => '2026-11-04 10:00:00']);

        $this->actingAs($user)
            ->get(route('generations.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('History')
                ->has('generations', 3)
                ->where('generations.0.id', $newest->id)
                ->where('generations.1.id', $middle->id)
                ->where('generations.2.id', $oldest->id)
                ->where('generations', fn ($list): bool => collect($list)->pluck('id')->doesntContain($foreign->id)));
    }

    public function test_item_shows_estimate_charge_image_and_error_as_strings(): void
    {
        $user = User::factory()->create();
        $succeeded = Generation::factory()->for($user)->succeeded()->create([
            'estimate_min_nanodollars' => 357781250,
            'estimate_max_nanodollars' => 467343750,
            'created_at' => '2026-11-03 10:00:00',
        ]);
        $failed = Generation::factory()->for($user)->failed()->create(['created_at' => '2026-11-02 10:00:00']);
        $queued = Generation::factory()->for($user)->create(['created_at' => '2026-11-01 10:00:00']);

        $this->actingAs($user)
            ->get(route('generations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('generations.0.id', $succeeded->id)
                ->where('generations.0.status', 'succeeded')
                ->where('generations.0.prompt', 'A lighthouse at dawn')
                ->where('generations.0.size', '1024x1024')
                ->where('generations.0.quality', 'medium')
                ->where('generations.0.reference_image_count', 0)
                ->where('generations.0.estimate_min', '0.357781250')
                ->where('generations.0.estimate_max', '0.467343750')
                ->where('generations.0.charge', '0.381887500')
                ->where('generations.0.image_url', 'https://pixelforge.test/images/example.png?signature=abc')
                ->where('generations.0.image_url_expires_at', fn ($value): bool => is_string($value) && str_starts_with($value, '2026-11-05'))
                ->where('generations.0.error_message', null)
                ->where('generations.0.completed_at', fn ($value): bool => is_string($value) && str_starts_with($value, '2026-11-04'))
                ->where('generations.1.id', $failed->id)
                ->where('generations.1.status', 'failed')
                ->where('generations.1.charge', null)
                ->where('generations.1.image_url', null)
                ->where('generations.1.error_message', 'Something went wrong on our side while generating. You were not charged; please retry.')
                ->where('generations.2.id', $queued->id)
                ->where('generations.2.status', 'queued')
                ->where('generations.2.charge', null)
                ->where('generations.2.image_url', null)
                ->where('generations.2.image_url_expires_at', null)
                ->where('generations.2.error_message', null)
                ->where('generations.2.completed_at', null)
                ->where('generations.2.estimate_min', '0.000000001')
                ->where('generations.2.estimate_max', '0.000000002'));
    }

    public function test_item_exposes_no_internal_fields(): void
    {
        $user = User::factory()->create();
        Generation::factory()->for($user)->succeeded()->create();

        $this->actingAs($user)
            ->get(route('generations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('generations.0', fn (Assert $item) => $item
                    ->missingAll([
                        'user_id',
                        'provider_id',
                        'rates',
                        'usage',
                        'cost_nanodollars',
                        'error_code',
                        'next_submit_at',
                    ])
                    ->etc()));
    }

    public function test_partial_reload_returns_only_generations(): void
    {
        $user = User::factory()->create();
        Generation::factory()->for($user)->processing()->create();

        $this->actingAs($user)
            ->get(route('generations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('History')
                ->has('generations', 1)
                ->has('status')
                ->reloadOnly('generations', fn (Assert $reload) => $reload
                    ->has('generations', 1)
                    ->missing('status')));
    }

    public function test_list_is_capped_at_50(): void
    {
        $user = User::factory()->create();
        Generation::factory()->for($user)->count(55)->create();

        $this->actingAs($user)
            ->get(route('generations.index'))
            ->assertInertia(fn (Assert $page) => $page->has('generations', 50));
    }

    public function test_store_redirects_to_history(): void
    {
        Http::fake([
            'https://pixelforge.test/v1/pricing' => Http::response(
                json_decode((string) file_get_contents(base_path('tests/Fixtures/pixelforge_pricing.json')), true),
                200,
            ),
        ]);
        Queue::fake();
        config()->set('services.pixelforge.key', 'test-pixelforge-key');
        config()->set('services.pixelforge.base_url', 'https://pixelforge.test/v1');

        $this->actingAs(User::factory()->create())
            ->post(route('generations.store'), [
                'prompt' => 'A lighthouse at dawn',
                'size' => '1024x1024',
                'quality' => 'low',
            ])
            ->assertRedirect(route('generations.index'))
            ->assertSessionHas('status');

        Queue::assertPushed(SubmitGeneration::class, 1);
    }
}
