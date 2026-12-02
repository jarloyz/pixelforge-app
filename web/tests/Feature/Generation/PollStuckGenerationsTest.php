<?php

declare(strict_types=1);

namespace Tests\Feature\Generation;

use App\Application\ApplyProviderUpdate;
use App\Application\PollStuckGenerations;
use App\Application\RequestGeneration;
use App\Application\SubmitGeneration;
use App\Domain\Generation\GenerationStatus;
use App\Infrastructure\Persistence\Generation;
use App\Infrastructure\Persistence\LedgerEntry;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Throwable;

class PollStuckGenerationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.pixelforge.key', 'test-pixelforge-key');
        config()->set('services.pixelforge.base_url', 'https://pixelforge.test/v1');
    }

    private function stuck(Generation $generation, int $minutes = 3): Generation
    {
        $generation->forceFill(['updated_at' => now()->subMinutes($minutes)])->save();

        return $generation;
    }

    private function url(Generation $generation): string
    {
        return 'https://pixelforge.test/v1/generations/'.$generation->provider_id;
    }

    /**
     * The generation object of docs/SPEC.md for the given row.
     *
     * @return array<string, mixed>
     */
    private function snapshot(Generation $generation, string $status): array
    {
        $snapshot = [
            'id' => $generation->provider_id,
            'object' => 'generation',
            'status' => $status,
            'prompt' => 'A lighthouse at dawn',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'metadata' => ['local_id' => $generation->id],
            'image_url' => null,
            'image_url_expires_at' => null,
            'usage' => null,
            'rates' => $generation->rates,
            'error' => null,
            'completed_at' => null,
        ];

        if ($status === 'succeeded') {
            $snapshot['image_url'] = 'https://pixelforge.test/images/example.png?signature=abc';
            $snapshot['image_url_expires_at'] = '2026-12-02T14:03:29Z';
            $snapshot['usage'] = [
                'input_text_tokens' => 12,
                'input_image_tokens' => 765,
                'output_tokens' => 6450,
                'reasoning_tokens' => 3184,
                'total_tokens' => 10411,
            ];
            $snapshot['completed_at'] = '2026-12-01T14:03:29Z';
        }

        if ($status === 'failed') {
            $snapshot['error'] = ['code' => 'internal_error', 'message' => 'Something went wrong on our side while generating. You were not charged; please retry.'];
            $snapshot['completed_at'] = '2026-12-01T14:03:29Z';
        }

        return $snapshot;
    }

    private function run_poller(): int
    {
        return app(PollStuckGenerations::class)->handle();
    }

    private function ledgerCount(Generation $generation, string $type): int
    {
        return LedgerEntry::where('generation_id', $generation->id)->where('type', $type)->count();
    }

    public function test_stuck_generation_is_polled_and_charged_once(): void
    {
        $generation = $this->stuck(Generation::factory()->processing()->create());
        Http::fake([$this->url($generation) => Http::response($this->snapshot($generation, 'succeeded'), 200)]);

        $this->assertSame(1, $this->run_poller());

        Http::assertSentCount(1);
        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(305510000, $generation->cost_nanodollars);
        $this->assertSame(381887500, $generation->charge_nanodollars);
        $this->assertSame(1, $this->ledgerCount($generation, LedgerEntry::TYPE_CHARGE));
        $this->assertSame(1, $this->ledgerCount($generation, LedgerEntry::TYPE_PROVIDER_COST));
    }

    public function test_poll_then_late_webhook_snapshot_still_charges_once(): void
    {
        $generation = $this->stuck(Generation::factory()->processing()->create());
        $snapshot = $this->snapshot($generation, 'succeeded');
        Http::fake([$this->url($generation) => Http::response($snapshot, 200)]);

        $this->run_poller();
        ApplyProviderUpdate::dispatchSync($snapshot, 'evt_late');

        $this->assertSame(GenerationStatus::Succeeded, $generation->refresh()->status);
        $this->assertSame(1, $this->ledgerCount($generation, LedgerEntry::TYPE_CHARGE));
        $this->assertSame(1, $this->ledgerCount($generation, LedgerEntry::TYPE_PROVIDER_COST));
    }

    public function test_polled_failed_generation_costs_nothing(): void
    {
        $generation = $this->stuck(Generation::factory()->processing()->create());
        Http::fake([$this->url($generation) => Http::response($this->snapshot($generation, 'failed'), 200)]);

        $this->run_poller();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame('internal_error', $generation->error_code);
        $this->assertNull($generation->charge_nanodollars);
        $this->assertSame(0, LedgerEntry::where('generation_id', $generation->id)->count());
    }

    public function test_still_processing_at_the_provider_changes_nothing(): void
    {
        $generation = $this->stuck(Generation::factory()->processing()->create());
        Http::fake([$this->url($generation) => Http::response($this->snapshot($generation, 'processing'), 200)]);

        $this->run_poller();
        $this->run_poller();

        Http::assertSentCount(2);
        $generation->refresh();
        $this->assertSame(GenerationStatus::Processing, $generation->status);
        $this->assertNull($generation->charge_nanodollars);
        $this->assertSame(0, LedgerEntry::where('generation_id', $generation->id)->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, int}>
     */
    public static function notStuck(): array
    {
        return [
            'updated 1 minute ago' => [[], 1],
            'succeeded' => [['status' => GenerationStatus::Succeeded], 3],
            'failed' => [['status' => GenerationStatus::Failed], 3],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    #[DataProvider('notStuck')]
    public function test_recent_or_final_generations_are_not_polled(array $attributes, int $minutes): void
    {
        Http::fake();
        Queue::fake();
        $generation = Generation::factory()->processing()->create($attributes);
        $this->stuck($generation, $minutes);

        $this->assertSame(0, $this->run_poller());

        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_provider_error_on_one_row_does_not_stop_the_next(): void
    {
        $prompt = 'A very secret lighthouse prompt';
        $first = $this->stuck(Generation::factory()->processing()->create(['prompt' => $prompt]), 5);
        $second = $this->stuck(Generation::factory()->processing()->create(['prompt' => $prompt]), 3);
        Http::fake([
            $this->url($first) => Http::response(['error' => ['type' => 'api_error', 'code' => 'overloaded', 'message' => 'Busy: '.$prompt]], 503),
            $this->url($second) => Http::response($this->snapshot($second, 'succeeded'), 200),
        ]);

        $logged = [];
        Log::listen(function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event;
        });

        $this->run_poller();

        Http::assertSentCount(2);
        $this->assertSame(GenerationStatus::Processing, $first->refresh()->status);
        $this->assertSame(GenerationStatus::Succeeded, $second->refresh()->status);
        $this->assertSame(1, $this->ledgerCount($second, LedgerEntry::TYPE_CHARGE));

        $warnings = array_values(array_filter($logged, fn (MessageLogged $event): bool => $event->level === 'warning'));
        $this->assertCount(1, $warnings);
        $this->assertSame($first->id, $warnings[0]->context['generation_id']);
        $this->assertSame('overloaded', $warnings[0]->context['providerCode']);

        foreach ($logged as $event) {
            $this->assertStringNotContainsString($prompt, $event->message);
            $this->assertStringNotContainsString($prompt, json_encode($event->context, JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '');
            foreach ($event->context as $value) {
                $this->assertNotInstanceOf(Throwable::class, $value);
            }
        }
    }

    public function test_stuck_generation_without_provider_id_is_submitted_again_with_the_same_id(): void
    {
        Http::fake();
        Queue::fake();
        $generation = $this->stuck(Generation::factory()->create());

        $this->assertSame(1, $this->run_poller());

        Http::assertNothingSent();
        Queue::assertPushed(SubmitGeneration::class, 1);
        Queue::assertPushed(SubmitGeneration::class, fn (SubmitGeneration $job): bool => $job->generationId === $generation->id && $job->attempt === 1);
        $this->assertNotNull($generation->refresh()->next_submit_at);
    }

    public function test_generation_with_a_retry_scheduled_is_not_submitted_again(): void
    {
        Queue::fake();
        $generation = $this->stuck(Generation::factory()->create(['next_submit_at' => now()->addMinutes(10)]));

        $this->run_poller();

        Queue::assertNothingPushed();
        $this->assertTrue($generation->refresh()->next_submit_at?->isFuture() ?? false);
    }

    public function test_first_job_not_yet_run_is_not_submitted_again(): void
    {
        Queue::fake();
        $body = json_decode((string) file_get_contents(base_path('tests/Fixtures/pixelforge_pricing.json')), true);
        Http::fake(['https://pixelforge.test/v1/pricing' => Http::response($body, 200)]);
        $generation = app(RequestGeneration::class)->handle(User::factory()->create(), 'A lighthouse', '1024x1024', 'medium', []);
        Queue::assertPushed(SubmitGeneration::class, 1);

        // The row looks stuck by updated_at, but its first job was dispatched just now.
        $this->stuck($generation);

        $this->assertSame(0, $this->run_poller());

        Queue::assertPushed(SubmitGeneration::class, 1);
        $this->assertNotNull($generation->refresh()->next_submit_at);
    }

    public function test_resubmit_is_not_repeated_on_the_next_minute(): void
    {
        Queue::fake();
        $this->stuck(Generation::factory()->create());

        $this->run_poller();
        $this->travel(60)->seconds();
        $this->run_poller();

        Queue::assertPushed(SubmitGeneration::class, 1);

        $this->travel(120)->seconds();
        $this->run_poller();

        Queue::assertPushed(SubmitGeneration::class, 2);
    }

    public function test_run_is_capped_at_50_rows(): void
    {
        Queue::fake();

        foreach (range(1, 55) as $ignored) {
            $this->stuck(Generation::factory()->create());
        }

        $this->assertSame(50, $this->run_poller());

        Queue::assertPushed(SubmitGeneration::class, 50);
    }

    public function test_command_is_scheduled_every_minute(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains((string) $event->command, 'generations:poll-stuck'));

        $this->assertCount(1, $events);
        $this->assertSame('* * * * *', $events->first()->expression);
    }

    public function test_command_runs_the_use_case_and_prints_the_count(): void
    {
        Queue::fake();
        $this->stuck(Generation::factory()->create());

        $this->artisan('generations:poll-stuck')
            ->expectsOutputToContain('1')
            ->assertSuccessful();

        Queue::assertPushed(SubmitGeneration::class, 1);
    }
}
