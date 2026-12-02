# Slice 2 — ApplyProviderUpdate: transition and charge in one transaction   (HU4-HU5 · pixelforge · Application · risk: high)

Paths under `/home/jarloyz/estudio/pixelforge-app/web`. TDD. core_architecture §4.1, §4.3-§4.5; ARCHITECTURE.md "Transition rule"; DECISIONS #2, #6, #7, #55-#59.

- **Create/modify:**
  - `app/Application/ApplyProviderUpdate.php` — queued job (same traits as `SubmitGeneration`), `public int $tries = 3`, `public int $backoff = 5`. `__construct(public array $snapshot, public ?string $eventId = null)`: `$snapshot` is the provider's generation object (a webhook's `data.object` or the answer of `getGeneration`); `$eventId` is the `evt_` id, null from the poller. One public method `handle(PricingService $pricing): void`.
  - `tests/Feature/Billing/ApplyProviderUpdateTest.php`
- **Read before editing:** `app/Application/SubmitGeneration.php` (job style, lock pattern of `markFailed`, log helper); `app/Domain/Pricing/PricingService.php` (`actual(array $usage, array $rates): Money`); `app/Domain/Money/Markup.php`; `app/Domain/Generation/GenerationStatus.php`; the models in `app/Infrastructure/Persistence/`.
- **Behaviour of `handle`, in order:**
  1. New status = `GenerationStatus::tryFrom` of a string `status`. None: step 7.
  2. Row id = `metadata.local_id` when it is a string and `Str::isUuid`; else the row whose `provider_id` equals a non-empty string snapshot `id`. No row: step 7.
  3. Steps 4-6 run in one `DB::transaction` on the row re-read with `lockForUpdate()`.
  4. Stored `provider_id` set and different from the snapshot `id`: step 7. Stored `provider_id` null: set it; stored `rates` null and snapshot `rates` an array: store them (#56). Saved even when no transition follows.
  5. `! $row->status->canTransitionTo($new)`: nothing else changes (row `failed` + snapshot `succeeded`: log a warning, #59).
  6. Transition:
     - `processing`: `status` only.
     - `failed`: `status`, `error_code` / `error_message` from string `error.code` / `error.message` (else `generation_failed` and a fixed readable text), `completed_at`. No ledger row.
     - `succeeded`: `cost = $pricing->actual($snapshot['usage'], $row->rates)`, `charge = Markup::apply($cost)`. Set `status`, `usage`, `image_url`, `image_url_expires_at`, `cost_nanodollars`, `charge_nanodollars`, `completed_at`; create two `LedgerEntry` rows (`TYPE_PROVIDER_COST` = cost, `TYPE_CHARGE` = charge) with the row's `user_id`, its id and `occurred_at` = `completed_at`. `usage` or `rates` not arrays, or `actual()` throwing: the exception leaves `handle`, so the transaction rolls back (#57).
  7. `$eventId` not null: set `webhook_events.processed_at = now()` for that `event_id` (also for ignored snapshots; never reached when step 6 threw).
  - `completed_at` = the snapshot's `completed_at` parsed as UTC when a non-empty string, else `now()`. `image_url` is stored only when it is a string starting with `https://`.
  - Logs: ids, statuses and codes only; never the snapshot, the prompt or an exception.
- **Tests (no outbound HTTP, so no `Http::fake()`; the global stray guard stays on):**
  - `test_processing_moves_a_queued_generation` (AC5)
  - `test_succeeded_stores_the_result_and_writes_charge_and_provider_cost` (AC6; docs usage and rates: cost 305510000, charge 381887500; 2 ledger rows with the owner's `user_id`; `occurred_at` = `completed_at` = 2026-11-04 14:03:29 UTC)
  - `test_charge_rounds_up_to_the_nanodollar` (AC6; row rates `input_text_tokens` `"0.001"`, 1 text token, the rest 0: cost 1, charge 2)
  - `test_applying_succeeded_twice_charges_once` (AC6)
  - `test_updates_never_leave_a_final_state` (AC5; data provider: processing, failed and queued after succeeded; succeeded and processing after failed; queued after processing. Row and ledger count unchanged)
  - `test_failed_stores_the_error_and_writes_no_ledger_entry` (AC7)
  - `test_update_before_the_submit_returned_fills_provider_id_and_rates` (AC8; row with `provider_id` and `rates` null, found by `metadata.local_id`, charged with the snapshot rates)
  - `test_cost_uses_the_rates_stored_on_the_generation` (AC9; row rates differ from the snapshot's)
  - `test_succeeded_without_usable_usage_changes_nothing` (AC9; data provider: `usage` null, a usage key missing, a rate `"0.0001"`; exception expected, row still `processing`, 0 ledger rows, `processed_at` null)
  - `test_unknown_or_mismatched_snapshot_is_ignored` (data provider: unknown UUID; `local_id` not a UUID with an unknown `gen_` id; snapshot `id` different from the stored one; status `cancelled`; status not a string. No change, no exception)
  - `test_marks_the_webhook_event_processed` (with and without a transition)
  - `test_logs_no_prompt_and_no_snapshot` (AC14; `Log::spy()`)
- **Test infrastructure:** `Tests\TestCase` + `RefreshDatabase`; rows from the `Generation::factory()` states of slice 1; run `(new ApplyProviderUpdate($snapshot))->handle(app(PricingService::class))`. Snapshot = a private helper returning the succeeded object of `/home/jarloyz/estudio/pixelforge-app/docs/SPEC.md` lines 104-131 with `metadata` = `['local_id' => <row id>]`, overridable per test.
- **Invariants & edge cases:**
  - The status write and both ledger inserts share one transaction; no ledger write exists outside it. A unique-index violation is never caught.
  - Cost never reads `/v1/pricing`, `GetPricing` or the cache.
  - No float: `Money::$nanodollars` goes straight to the columns.
  - The ledger `user_id` comes from the locked row, never from the snapshot.
- **Done when:** the test file is green and `tests/Feature/Generation` is still green.
