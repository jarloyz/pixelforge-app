<?php

declare(strict_types=1);

namespace Tests\Feature\Generation;

use App\Application\SubmitGeneration;
use App\Domain\Generation\GenerationStatus;
use App\Infrastructure\Persistence\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GenerateTest extends TestCase
{
    use RefreshDatabase;

    private const PRICING_URL = 'https://pixelforge.test/v1/pricing';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.pixelforge.key', 'test-pixelforge-key');
        config()->set('services.pixelforge.base_url', 'https://pixelforge.test/v1');
    }

    private function fakePricing(): void
    {
        $body = json_decode((string) file_get_contents(base_path('tests/Fixtures/pixelforge_pricing.json')), true);

        Http::fake([self::PRICING_URL => Http::response($body, 200)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validInput(): array
    {
        return [
            'prompt' => str_repeat('a', 400),
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => ['https://example.com/a.png', 'https://example.com/b.png'],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function guestRoutes(): array
    {
        return [
            'page' => ['get', '/generate'],
            'estimate' => ['post', '/generations/estimate'],
            'store' => ['post', '/generations'],
        ];
    }

    #[DataProvider('guestRoutes')]
    public function test_guest_is_redirected(string $method, string $uri): void
    {
        $this->{$method}($uri)->assertRedirect(route('login'));
    }

    public function test_generate_page_renders_with_options(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('generations.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Generate')
                ->where('sizes', ['1024x1024', '1536x1024', '1024x1536'])
                ->where('qualities', ['low', 'medium', 'high'])
                ->where('maxReferenceImages', 4)
                ->where('maxPromptCharacters', 4000)
                ->where('status', null));
    }

    public function test_estimate_returns_the_docs_range(): void
    {
        $this->fakePricing();
        $this->actingAs(User::factory()->create());

        $this->postJson(route('generations.estimate'), [
            'prompt' => str_repeat('a', 400),
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_image_count' => 2,
        ])
            ->assertOk()
            ->assertExactJson(['min' => '0.357781250', 'max' => '0.467343750']);
    }

    public function test_estimate_counts_unicode_characters(): void
    {
        $this->fakePricing();
        $this->actingAs(User::factory()->create());

        $emoji = $this->postJson(route('generations.estimate'), [
            'prompt' => '😀😀😀😀',
            'size' => '1024x1024',
            'quality' => 'low',
            'reference_image_count' => 0,
        ])->assertOk()->json();

        $letters = $this->postJson(route('generations.estimate'), [
            'prompt' => 'abcd',
            'size' => '1024x1024',
            'quality' => 'low',
            'reference_image_count' => 0,
        ])->assertOk()->json();

        $this->assertSame($letters, $emoji);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidEstimates(): array
    {
        $valid = ['prompt' => 'hello', 'size' => '1024x1024', 'quality' => 'low', 'reference_image_count' => 0];

        return [
            'prompt too long' => [['prompt' => str_repeat('a', 4001)] + $valid, 'prompt'],
            'bad size' => [['size' => '1x1'] + $valid, 'size'],
            'bad quality' => [['quality' => 'ultra'] + $valid, 'quality'],
            'negative count' => [['reference_image_count' => -1] + $valid, 'reference_image_count'],
            'too many images' => [['reference_image_count' => 5] + $valid, 'reference_image_count'],
            'missing count' => [array_diff_key($valid, ['reference_image_count' => 0]), 'reference_image_count'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidEstimates')]
    public function test_estimate_rejects_invalid_input(array $input, string $field): void
    {
        $this->fakePricing();
        $this->actingAs(User::factory()->create());

        $this->postJson(route('generations.estimate'), $input)
            ->assertStatus(422)
            ->assertJsonValidationErrors($field);

        Http::assertNothingSent();
    }

    public function test_pricing_is_fetched_once_in_5_minutes(): void
    {
        $this->fakePricing();
        $this->actingAs(User::factory()->create());
        $input = ['prompt' => 'hello', 'size' => '1024x1024', 'quality' => 'low', 'reference_image_count' => 0];

        $this->postJson(route('generations.estimate'), $input)->assertOk();
        $this->postJson(route('generations.estimate'), $input)->assertOk();
        Http::assertSentCount(1);

        $this->travel(301)->seconds();

        $this->postJson(route('generations.estimate'), $input)->assertOk();
        Http::assertSentCount(2);
    }

    public function test_pricing_unavailable_gives_a_readable_error(): void
    {
        Http::fake([self::PRICING_URL => Http::response(
            ['error' => ['type' => 'api_error', 'code' => 'overloaded', 'message' => 'Busy']],
            503,
        )]);
        $this->actingAs(User::factory()->create());

        $response = $this->postJson(route('generations.estimate'), [
            'prompt' => 'hello',
            'size' => '1024x1024',
            'quality' => 'low',
            'reference_image_count' => 0,
        ])->assertStatus(503);

        $this->assertIsString($response->json('message'));
        $this->assertNotSame('', $response->json('message'));
    }

    public function test_store_creates_a_queued_generation_and_dispatches_submit(): void
    {
        $this->fakePricing();
        Queue::fake();
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post(route('generations.store'), $this->validInput())
            ->assertRedirect(route('generations.create'))
            ->assertSessionHas('status');

        $this->assertSame(1, Generation::count());
        $generation = Generation::firstOrFail();
        $this->assertSame($user->id, $generation->user_id);
        $this->assertSame(GenerationStatus::Queued, $generation->status);
        $this->assertSame(357781250, $generation->estimate_min_nanodollars);
        $this->assertSame(467343750, $generation->estimate_max_nanodollars);
        $this->assertNull($generation->provider_id);
        $this->assertSame(['https://example.com/a.png', 'https://example.com/b.png'], $generation->reference_images);

        Queue::assertPushed(SubmitGeneration::class, 1);
        Queue::assertPushed(SubmitGeneration::class, fn (SubmitGeneration $job): bool => $job->generationId === $generation->id);
    }

    public function test_store_is_limited_to_10_per_minute_per_user(): void
    {
        $this->fakePricing();
        Queue::fake();
        $this->actingAs(User::factory()->create());

        for ($i = 0; $i < 10; $i++) {
            $this->post(route('generations.store'), $this->validInput())
                ->assertRedirect(route('generations.create'));
        }

        $this->post(route('generations.store'), $this->validInput())->assertStatus(429);

        $this->assertSame(10, Generation::count());
        Queue::assertPushed(SubmitGeneration::class, 10);
    }

    public function test_estimate_calls_do_not_use_up_the_store_limit(): void
    {
        $this->fakePricing();
        Queue::fake();
        $this->actingAs(User::factory()->create());
        $estimate = ['prompt' => 'hello', 'size' => '1024x1024', 'quality' => 'low', 'reference_image_count' => 0];

        for ($i = 0; $i < 15; $i++) {
            $this->postJson(route('generations.estimate'), $estimate)->assertOk();
        }

        for ($i = 0; $i < 10; $i++) {
            $this->post(route('generations.store'), $this->validInput())
                ->assertRedirect(route('generations.create'));
        }

        $this->post(route('generations.store'), $this->validInput())->assertStatus(429);

        $this->assertSame(10, Generation::count());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidStores(): array
    {
        $valid = [
            'prompt' => 'hello',
            'size' => '1024x1024',
            'quality' => 'low',
            'reference_images' => ['https://example.com/a.png'],
        ];

        return [
            'empty prompt' => [['prompt' => ''] + $valid, 'prompt'],
            'prompt over 4000' => [['prompt' => str_repeat('a', 4001)] + $valid, 'prompt'],
            'bad size' => [['size' => '10x10'] + $valid, 'size'],
            'bad quality' => [['quality' => 'ultra'] + $valid, 'quality'],
            'five urls' => [['reference_images' => array_fill(0, 5, 'https://example.com/a.png')] + $valid, 'reference_images'],
            'ftp url' => [['reference_images' => ['ftp://example.com/a.png']] + $valid, 'reference_images.0'],
            'not a url' => [['reference_images' => ['not a url']] + $valid, 'reference_images.0'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidStores')]
    public function test_store_rejects_invalid_input_and_creates_nothing(array $input, string $field): void
    {
        $this->fakePricing();
        Queue::fake();
        $this->actingAs(User::factory()->create());

        $this->post(route('generations.store'), $input)->assertSessionHasErrors($field);

        $this->assertSame(0, Generation::count());
        Queue::assertNothingPushed();
    }

    public function test_store_ignores_id_and_user_id_from_input(): void
    {
        $this->fakePricing();
        Queue::fake();
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($user);

        $this->post(route('generations.store'), $this->validInput() + [
            'id' => '11111111-1111-4111-8111-111111111111',
            'user_id' => $other->id,
        ])->assertRedirect(route('generations.create'));

        $generation = Generation::firstOrFail();
        $this->assertSame($user->id, $generation->user_id);
        $this->assertNotSame('11111111-1111-4111-8111-111111111111', $generation->id);
    }

    public function test_store_without_pricing_creates_nothing(): void
    {
        Http::fake([self::PRICING_URL => Http::response(
            ['error' => ['type' => 'api_error', 'code' => 'overloaded', 'message' => 'Busy']],
            503,
        )]);
        Queue::fake();
        $this->actingAs(User::factory()->create());

        $this->post(route('generations.store'), $this->validInput())->assertSessionHasErrors('pricing');

        $this->assertSame(0, Generation::count());
        Queue::assertNothingPushed();
        Http::assertSent(fn (Request $request): bool => $request->url() === self::PRICING_URL);
    }
}
