<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Infrastructure\Persistence\Generation;
use App\Infrastructure\Persistence\LedgerEntry;
use App\Infrastructure\Persistence\WebhookEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LedgerSchemaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function entry(Generation $generation, string $type, int $amount): array
    {
        return [
            'user_id' => $generation->user_id,
            'generation_id' => $generation->id,
            'type' => $type,
            'amount_nanodollars' => $amount,
            'occurred_at' => '2026-11-04 14:03:29',
        ];
    }

    public function test_second_ledger_entry_of_the_same_type_for_a_generation_is_refused(): void
    {
        $generation = Generation::factory()->succeeded()->create();
        LedgerEntry::create($this->entry($generation, LedgerEntry::TYPE_CHARGE, 381887500));

        $this->expectException(QueryException::class);

        LedgerEntry::create($this->entry($generation, LedgerEntry::TYPE_CHARGE, 381887500));
    }

    public function test_charge_and_provider_cost_can_coexist(): void
    {
        $generation = Generation::factory()->succeeded()->create();

        LedgerEntry::create($this->entry($generation, LedgerEntry::TYPE_CHARGE, 381887500));
        LedgerEntry::create($this->entry($generation, LedgerEntry::TYPE_PROVIDER_COST, 305510000));

        $this->assertSame(2, LedgerEntry::where('generation_id', $generation->id)->count());
    }

    public function test_insert_or_ignore_keeps_one_webhook_event_per_event_id(): void
    {
        $row = [
            'event_id' => 'evt_1',
            'type' => 'generation.succeeded',
            'payload' => '{"id":"evt_1"}',
            'delivery_attempt' => 1,
            'received_at' => '2026-11-04 14:03:30',
        ];

        $this->assertSame(1, DB::table('webhook_events')->insertOrIgnore($row));
        $this->assertSame(0, DB::table('webhook_events')->insertOrIgnore($row));
        $this->assertSame(1, WebhookEvent::count());
    }

    public function test_ledger_entries_survive_user_deletion(): void
    {
        $generation = Generation::factory()->succeeded()->create();
        LedgerEntry::create($this->entry($generation, LedgerEntry::TYPE_CHARGE, 381887500));
        LedgerEntry::create($this->entry($generation, LedgerEntry::TYPE_PROVIDER_COST, 305510000));

        User::query()->whereKey($generation->user_id)->delete();

        $this->assertSame(0, Generation::count());
        $this->assertSame(2, LedgerEntry::count());
        foreach (LedgerEntry::all() as $row) {
            $this->assertNull($row->user_id);
            $this->assertNull($row->generation_id);
        }
        $this->assertSame(381887500, LedgerEntry::where('type', 'charge')->firstOrFail()->amount_nanodollars);
        $this->assertSame(305510000, LedgerEntry::where('type', 'provider_cost')->firstOrFail()->amount_nanodollars);
    }

    public function test_factory_states_cast_the_new_columns(): void
    {
        $succeeded = Generation::factory()->succeeded()->create()->fresh();
        $failed = Generation::factory()->failed()->create()->fresh();
        $submitted = Generation::factory()->submitted()->create()->fresh();
        $processing = Generation::factory()->processing()->create()->fresh();

        $this->assertNotNull($succeeded);
        $this->assertSame(305510000, $succeeded->cost_nanodollars);
        $this->assertSame(381887500, $succeeded->charge_nanodollars);
        $this->assertIsArray($succeeded->usage);
        $this->assertSame(10411, $succeeded->usage['total_tokens']);
        $this->assertInstanceOf(CarbonImmutable::class, $succeeded->completed_at);
        $this->assertStringStartsWith('https://', (string) $succeeded->image_url);

        $this->assertNotNull($failed);
        $this->assertNotNull($failed->error_code);
        $this->assertInstanceOf(CarbonImmutable::class, $failed->completed_at);
        $this->assertNull($failed->charge_nanodollars);

        $this->assertNotNull($submitted);
        $this->assertStringStartsWith('gen_', (string) $submitted->provider_id);
        $this->assertSame('40.00', $submitted->rates['output_tokens']);

        $this->assertNotNull($processing);
        $this->assertSame('processing', $processing->status->value);
        $this->assertNull($processing->next_submit_at);
    }
}
