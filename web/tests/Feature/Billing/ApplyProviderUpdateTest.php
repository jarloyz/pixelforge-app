<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Application\ApplyProviderUpdate;
use App\Domain\Generation\GenerationStatus;
use App\Domain\Pricing\PricingService;
use App\Infrastructure\Persistence\Generation;
use App\Infrastructure\Persistence\LedgerEntry;
use App\Infrastructure\Persistence\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ApplyProviderUpdateTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The succeeded object of the docs (SPEC.md), pointing at the given row.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function snapshot(Generation $row, array $overrides = []): array
    {
        return array_replace([
            'id' => $row->provider_id ?? 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
            'object' => 'generation',
            'status' => 'succeeded',
            'prompt' => 'A lighthouse on a cliff at dawn, oil painting',
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => ['https://example.com/style.png'],
            'metadata' => ['local_id' => $row->id],
            'image_url' => 'https://pixelforge.promptedit.dev/images/gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K.png?expires=1762351409&signature=abc',
            'image_url_expires_at' => '2026-11-05T14:03:29Z',
            'usage' => [
                'input_text_tokens' => 12,
                'input_image_tokens' => 765,
                'output_tokens' => 6450,
                'reasoning_tokens' => 3184,
                'total_tokens' => 10411,
            ],
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'error' => null,
            'created_at' => '2026-11-04T14:03:11Z',
            'started_at' => '2026-11-04T14:03:13Z',
            'completed_at' => '2026-11-04T14:03:29Z',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function apply(array $snapshot, ?string $eventId = null): void
    {
        (new ApplyProviderUpdate($snapshot, $eventId))->handle(app(PricingService::class));
    }

    public function test_processing_moves_a_queued_generation(): void
    {
        $row = Generation::factory()->submitted()->create();

        $this->apply($this->snapshot($row, ['status' => 'processing', 'usage' => null, 'image_url' => null]));

        $this->assertSame(GenerationStatus::Processing, $row->fresh()->status);
        $this->assertSame(0, LedgerEntry::count());
    }

    public function test_succeeded_stores_the_result_and_writes_charge_and_provider_cost(): void
    {
        $row = Generation::factory()->processing()->create();

        $this->apply($this->snapshot($row));

        $fresh = $row->fresh();
        $this->assertSame(GenerationStatus::Succeeded, $fresh->status);
        $this->assertSame(305510000, $fresh->cost_nanodollars);
        $this->assertSame(381887500, $fresh->charge_nanodollars);
        $this->assertSame(10411, $fresh->usage['total_tokens']);
        $this->assertStringStartsWith('https://', (string) $fresh->image_url);
        $this->assertSame('2026-11-05 14:03:29', $fresh->image_url_expires_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-04 14:03:29', $fresh->completed_at?->utc()->format('Y-m-d H:i:s'));

        $this->assertSame(2, LedgerEntry::count());
        $cost = LedgerEntry::where('type', LedgerEntry::TYPE_PROVIDER_COST)->firstOrFail();
        $charge = LedgerEntry::where('type', LedgerEntry::TYPE_CHARGE)->firstOrFail();
        $this->assertSame(305510000, $cost->amount_nanodollars);
        $this->assertSame(381887500, $charge->amount_nanodollars);
        foreach ([$cost, $charge] as $entry) {
            $this->assertSame($row->user_id, $entry->user_id);
            $this->assertSame($row->id, $entry->generation_id);
            $this->assertSame('2026-11-04 14:03:29', $entry->occurred_at->utc()->format('Y-m-d H:i:s'));
        }
    }

    public function test_charge_rounds_up_to_the_nanodollar(): void
    {
        $row = Generation::factory()->processing()->create([
            'rates' => [
                'input_text_tokens' => '0.001',
                'input_image_tokens' => '0',
                'output_tokens' => '0',
                'reasoning_tokens' => '0',
            ],
        ]);

        $this->apply($this->snapshot($row, [
            'usage' => ['input_text_tokens' => 1, 'input_image_tokens' => 0, 'output_tokens' => 0, 'reasoning_tokens' => 0],
        ]));

        $fresh = $row->fresh();
        $this->assertSame(1, $fresh->cost_nanodollars);
        $this->assertSame(2, $fresh->charge_nanodollars);
        $this->assertSame(1, LedgerEntry::where('type', LedgerEntry::TYPE_PROVIDER_COST)->firstOrFail()->amount_nanodollars);
        $this->assertSame(2, LedgerEntry::where('type', LedgerEntry::TYPE_CHARGE)->firstOrFail()->amount_nanodollars);
    }

    public function test_applying_succeeded_twice_charges_once(): void
    {
        $row = Generation::factory()->processing()->create();
        $snapshot = $this->snapshot($row);

        $this->apply($snapshot, 'evt_one');
        $this->apply($snapshot, 'evt_two');

        $this->assertSame(2, LedgerEntry::count());
        $this->assertSame(1, LedgerEntry::where('type', LedgerEntry::TYPE_CHARGE)->count());
        $this->assertSame(381887500, $row->fresh()->charge_nanodollars);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function backwardsUpdates(): array
    {
        return [
            'processing after succeeded' => ['succeeded', 'processing'],
            'failed after succeeded' => ['succeeded', 'failed'],
            'queued after succeeded' => ['succeeded', 'queued'],
            'succeeded after failed' => ['failed', 'succeeded'],
            'processing after failed' => ['failed', 'processing'],
            'queued after processing' => ['processing', 'queued'],
        ];
    }

    #[DataProvider('backwardsUpdates')]
    public function test_updates_never_leave_a_final_state(string $state, string $incoming): void
    {
        $row = Generation::factory()->submitted()->{$state}()->create();
        $before = $row->fresh()->getAttributes();
        $entries = LedgerEntry::count();

        $this->apply($this->snapshot($row, [
            'status' => $incoming,
            'error' => $incoming === 'failed' ? ['code' => 'internal_error', 'message' => 'boom'] : null,
        ]));

        $this->assertSame($before, $row->fresh()->getAttributes());
        $this->assertSame($entries, LedgerEntry::count());
    }

    public function test_failed_stores_the_error_and_writes_no_ledger_entry(): void
    {
        $row = Generation::factory()->processing()->create();

        $this->apply($this->snapshot($row, [
            'status' => 'failed',
            'usage' => null,
            'image_url' => null,
            'error' => ['code' => 'generation_failed', 'message' => 'The model could not produce an image.'],
        ]));

        $fresh = $row->fresh();
        $this->assertSame(GenerationStatus::Failed, $fresh->status);
        $this->assertSame('generation_failed', $fresh->error_code);
        $this->assertSame('The model could not produce an image.', $fresh->error_message);
        $this->assertSame('2026-11-04 14:03:29', $fresh->completed_at?->utc()->format('Y-m-d H:i:s'));
        $this->assertNull($fresh->cost_nanodollars);
        $this->assertNull($fresh->charge_nanodollars);
        $this->assertSame(0, LedgerEntry::count());
    }

    public function test_failed_without_an_error_object_uses_a_default_code(): void
    {
        $row = Generation::factory()->processing()->create();

        $this->apply($this->snapshot($row, ['status' => 'failed', 'usage' => null, 'error' => null]));

        $fresh = $row->fresh();
        $this->assertSame('generation_failed', $fresh->error_code);
        $this->assertNotEmpty($fresh->error_message);
        $this->assertSame(0, LedgerEntry::count());
    }

    public function test_update_before_the_submit_returned_fills_provider_id_and_rates(): void
    {
        $row = Generation::factory()->create();
        $this->assertNull($row->provider_id);
        $this->assertNull($row->rates);

        $this->apply($this->snapshot($row, ['id' => 'gen_EARLY']));

        $fresh = $row->fresh();
        $this->assertSame('gen_EARLY', $fresh->provider_id);
        $this->assertSame('5.00', $fresh->rates['input_text_tokens']);
        $this->assertSame(GenerationStatus::Succeeded, $fresh->status);
        $this->assertSame(305510000, $fresh->cost_nanodollars);
        $this->assertSame(2, LedgerEntry::count());
    }

    public function test_update_with_an_older_status_still_fills_provider_id(): void
    {
        $row = Generation::factory()->processing()->create(['provider_id' => null, 'rates' => null]);

        $this->apply($this->snapshot($row, ['id' => 'gen_EARLY', 'status' => 'queued', 'usage' => null]));

        $fresh = $row->fresh();
        $this->assertSame('gen_EARLY', $fresh->provider_id);
        $this->assertNotNull($fresh->rates);
        $this->assertSame(GenerationStatus::Processing, $fresh->status);
    }

    public function test_cost_uses_the_rates_stored_on_the_generation(): void
    {
        $row = Generation::factory()->processing()->create([
            'rates' => [
                'input_text_tokens' => '1.00',
                'input_image_tokens' => '1.00',
                'output_tokens' => '1.00',
                'reasoning_tokens' => '1.00',
            ],
        ]);

        // The snapshot carries other rates; the stored ones win: 10411 tokens * 1000 nanodollars.
        $this->apply($this->snapshot($row));

        $fresh = $row->fresh();
        $this->assertSame(10411000, $fresh->cost_nanodollars);
        $this->assertSame(13013750, $fresh->charge_nanodollars);
        $this->assertSame('1.00', $fresh->rates['input_text_tokens']);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function unusableResults(): array
    {
        return [
            'usage null' => [['usage' => null]],
            'usage key missing' => [['usage' => ['input_text_tokens' => 1, 'input_image_tokens' => 1, 'output_tokens' => 1]]],
            'rate not exact' => [['rates' => ['input_text_tokens' => '0.0001', 'input_image_tokens' => '1', 'output_tokens' => '1', 'reasoning_tokens' => '1']]],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('unusableResults')]
    public function test_succeeded_without_usable_usage_changes_nothing(array $overrides): void
    {
        // Stored rates are used, so the unusable rate scenario is stored on the row itself.
        $row = Generation::factory()->processing()->create(
            isset($overrides['rates']) ? ['rates' => $overrides['rates']] : [],
        );
        WebhookEvent::create([
            'event_id' => 'evt_bad',
            'type' => 'generation.succeeded',
            'payload' => '{}',
            'received_at' => now(),
        ]);

        try {
            $this->apply($this->snapshot($row, $overrides), 'evt_bad');
            $this->fail('An exception was expected.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $fresh = $row->fresh();
        $this->assertSame(GenerationStatus::Processing, $fresh->status);
        $this->assertNull($fresh->cost_nanodollars);
        $this->assertNull($fresh->completed_at);
        $this->assertSame(0, LedgerEntry::count());
        $this->assertNull(WebhookEvent::where('event_id', 'evt_bad')->firstOrFail()->processed_at);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function ignoredSnapshots(): array
    {
        return [
            'unknown uuid' => ['unknown_uuid'],
            'local id not a uuid and unknown provider id' => ['bad_local_id'],
            'provider id differs from the stored one' => ['other_provider_id'],
            'unknown status' => ['cancelled'],
            'status not a string' => ['status_not_string'],
        ];
    }

    #[DataProvider('ignoredSnapshots')]
    public function test_unknown_or_mismatched_snapshot_is_ignored(string $case): void
    {
        $row = Generation::factory()->processing()->create();
        $before = $row->fresh()->getAttributes();

        $snapshot = match ($case) {
            'unknown_uuid' => $this->snapshot($row, ['id' => 'gen_NOBODY', 'metadata' => ['local_id' => '3f0e6c1e-5b0e-4f6f-9d63-0a1d2f6a7b11']]),
            'bad_local_id' => $this->snapshot($row, ['id' => 'gen_NOBODY', 'metadata' => ['local_id' => 'not-a-uuid']]),
            'other_provider_id' => $this->snapshot($row, ['id' => 'gen_SOMEONE_ELSE']),
            'cancelled' => $this->snapshot($row, ['status' => 'cancelled']),
            default => $this->snapshot($row, ['status' => 42]),
        };

        $this->apply($snapshot);

        $this->assertSame($before, $row->fresh()->getAttributes());
        $this->assertSame(0, LedgerEntry::count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsafeImageUrls(): array
    {
        return [
            'javascript scheme' => ['javascript:alert(1)'],
            'data scheme' => ['data:image/png;base64,AA'],
            'plain http' => ['http://example.com/a.png'],
        ];
    }

    #[DataProvider('unsafeImageUrls')]
    public function test_unsafe_image_url_is_not_stored(string $url): void
    {
        $row = Generation::factory()->processing()->create();

        $this->apply($this->snapshot($row, ['image_url' => $url]));

        $fresh = $row->fresh();
        $this->assertNull($fresh->image_url);
        $this->assertSame(GenerationStatus::Succeeded, $fresh->status);
        $this->assertSame(381887500, $fresh->charge_nanodollars);
        $this->assertSame(1, LedgerEntry::where('type', LedgerEntry::TYPE_CHARGE)->count());
    }

    public function test_provider_id_mismatch_is_logged_with_ids_only(): void
    {
        Log::spy();
        $row = Generation::factory()->processing()->create();

        $this->apply($this->snapshot($row, ['id' => 'gen_SOMEONE_ELSE', 'prompt' => 'SECRET-PROMPT-TEXT']));

        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context) use ($row): bool {
            return $context === [
                'generation_id' => $row->id,
                'stored_provider_id' => $row->provider_id,
                'snapshot_provider_id' => 'gen_SOMEONE_ELSE',
                'event_id' => null,
            ] && ! str_contains($message, 'SECRET-PROMPT-TEXT');
        });
    }

    public function test_row_is_found_by_provider_id_when_metadata_has_no_local_id(): void
    {
        $row = Generation::factory()->processing()->create();

        $this->apply($this->snapshot($row, ['metadata' => []]));

        $this->assertSame(GenerationStatus::Succeeded, $row->fresh()->status);
        $this->assertSame(2, LedgerEntry::count());
    }

    public function test_marks_the_webhook_event_processed(): void
    {
        foreach (['evt_applied', 'evt_ignored'] as $eventId) {
            WebhookEvent::create([
                'event_id' => $eventId,
                'type' => 'generation.succeeded',
                'payload' => '{}',
                'received_at' => now(),
            ]);
        }
        $row = Generation::factory()->processing()->create();

        $this->apply($this->snapshot($row), 'evt_applied');
        $this->apply($this->snapshot($row, ['status' => 'processing']), 'evt_ignored');

        $this->assertNotNull(WebhookEvent::where('event_id', 'evt_applied')->firstOrFail()->processed_at);
        $this->assertNotNull(WebhookEvent::where('event_id', 'evt_ignored')->firstOrFail()->processed_at);
    }

    public function test_the_poller_path_without_an_event_id_touches_no_event(): void
    {
        WebhookEvent::create([
            'event_id' => 'evt_other',
            'type' => 'generation.succeeded',
            'payload' => '{}',
            'received_at' => now(),
        ]);
        $row = Generation::factory()->processing()->create();

        $this->apply($this->snapshot($row));

        $this->assertNull(WebhookEvent::where('event_id', 'evt_other')->firstOrFail()->processed_at);
    }

    public function test_logs_no_prompt_and_no_snapshot(): void
    {
        Log::spy();
        $row = Generation::factory()->processing()->create(['prompt' => 'SECRET-PROMPT-TEXT']);
        $failed = Generation::factory()->submitted()->failed()->create();

        $this->apply($this->snapshot($row, ['prompt' => 'SECRET-PROMPT-TEXT']));
        $this->apply($this->snapshot($failed, ['prompt' => 'SECRET-PROMPT-TEXT']));

        Log::shouldHaveReceived('info')->atLeast()->once();
        Log::shouldHaveReceived('warning')->atLeast()->once();
        foreach (['info', 'warning'] as $level) {
            Log::shouldHaveReceived($level)->withArgs(function (...$args): bool {
                $logged = json_encode($args, JSON_THROW_ON_ERROR);

                return ! str_contains($logged, 'SECRET-PROMPT-TEXT')
                    && ! str_contains($logged, 'pixelforge.promptedit.dev')
                    && ! str_contains($logged, 'oil painting');
            });
        }
    }
}
