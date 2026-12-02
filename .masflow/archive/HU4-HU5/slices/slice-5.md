# Slice 5 — Scheduled poller for stuck generations   (HU4-HU5 · pixelforge · Application + Console · risk: high)

Paths under `/home/jarloyz/estudio/pixelforge-app/web`. TDD. core_architecture §3 State, §4.3, §4.7; ARCHITECTURE.md "Flows" 4; DECISIONS #9, #15, #60-#62.

- **Create/modify:**
  - `app/Application/PollStuckGenerations.php` — use case, constructor `(private readonly ImageProvider $provider)`, one public method `handle(): int` (rows handled). Constants `STUCK_AFTER_SECONDS = 120`, `MAX_ROWS_PER_RUN = 50`.
  - `app/Console/Commands/PollStuckGenerationsCommand.php` — signature `generations:poll-stuck`; calls the use case, prints the count, returns success. No logic.
  - `routes/console.php` — `Schedule::command('generations:poll-stuck')->everyMinute()->withoutOverlapping();`
  - `app/Application/SubmitGeneration.php` — in `waitForConcurrency` and `retryLater`, where the job dispatches itself again: store `next_submit_at = now + <the same delay>` on the row (#62). Nothing else changes.
  - `tests/Feature/Generation/PollStuckGenerationsTest.php`
  - `tests/Feature/Generation/SubmitGenerationTest.php` — add `test_redispatch_stores_when_the_next_attempt_is_due` (data provider: 503 with `Retry-After: 30` → now + 30; concurrency limit → now + 5).
- **Read before editing:** `app/Application/SubmitGeneration.php` (whole); `app/Application/ApplyProviderUpdate.php`; `app/Application/ImageProvider.php` (`getGeneration(string $id): array`, throws `PixelforgeError`); `routes/console.php`; `tests/Feature/Generation/SubmitGenerationTest.php` (fake and `Queue::fake()` style).
- **Behaviour of `handle`:**
  - Select rows with `status` in (`queued`, `processing`) and `updated_at <= now - 120 s`, oldest `updated_at` first, limit 50.
  - Row with a `provider_id`: `getGeneration($provider_id)`, then `ApplyProviderUpdate::dispatch($snapshot)` (no event id). The poller itself never writes a status, a cost or a ledger row.
  - Row without a `provider_id`: when `next_submit_at` is in the future, skip. Otherwise set `next_submit_at = now` (this also moves `updated_at`, so the row is not picked again for 2 minutes) and `SubmitGeneration::dispatch($row->id)` (attempt 1; the id is the `Idempotency-Key`, #15).
  - A `PixelforgeError` on one row: `Log::warning` with `generation_id`, `status`, `providerCode` only, then continue with the next row. The row is left as it is (#61).
- **Tests (`PollStuckGenerationsTest`; exactly one `Http::fake()` per method, lessons R1; fake URL `https://pixelforge.test/v1/generations/<gen id>`; rows are made stuck with `travel()` or by setting `updated_at` 3 minutes back):**
  - `test_stuck_generation_is_polled_and_charged_once` (AC12; fake returns the succeeded snapshot; row succeeded, 1 `charge` + 1 `provider_cost`; sync queue runs the job inline)
  - `test_poll_then_late_webhook_snapshot_still_charges_once` (AC12; after the poll, run `ApplyProviderUpdate` again with the same snapshot and an event id)
  - `test_polled_failed_generation_costs_nothing` (AC12)
  - `test_still_processing_at_the_provider_changes_nothing` (snapshot `processing`; row unchanged, polled again on the next run)
  - `test_recent_or_final_generations_are_not_polled` (data provider: updated 1 minute ago, succeeded, failed; `Http::assertNothingSent()`, nothing queued)
  - `test_provider_error_on_one_row_does_not_stop_the_next` (AC12; one fake with two URL patterns: first 503, second succeeded; second row charged, first unchanged; the log has ids and codes only)
  - `test_stuck_generation_without_provider_id_is_submitted_again_with_the_same_id` (AC13; `Queue::fake()`; `SubmitGeneration` pushed once with the row id and attempt 1; `next_submit_at` set; no HTTP)
  - `test_generation_with_a_retry_scheduled_is_not_submitted_again` (AC13; `next_submit_at` 10 minutes ahead, `updated_at` 3 minutes back; nothing pushed)
  - `test_resubmit_is_not_repeated_on_the_next_minute` (AC13; two runs 60 s apart push one job; a third run 2 minutes later pushes a second)
  - `test_run_is_capped_at_50_rows`
  - `test_command_is_scheduled_every_minute` (the `Schedule` has an event for `generations:poll-stuck` with expression `* * * * *`)
- **Test infrastructure:** `Tests\TestCase` + `RefreshDatabase`; rows from `Generation::factory()` states of slice 1 (`submitted()`, `processing()`); run `$this->artisan('generations:poll-stuck')` or `app(PollStuckGenerations::class)->handle()`. Snapshot: `/home/jarloyz/estudio/pixelforge-app/docs/SPEC.md` lines 104-131 with `id` = the row's `provider_id` and `metadata.local_id` = the row id. Error body: `{"error":{"type":"api_error","code":"overloaded","message":"..."}}`.
- **Invariants & edge cases:**
  - Webhook and poll share one path: the only writer of a provider result is `ApplyProviderUpdate`.
  - The new write in `SubmitGeneration` touches `next_submit_at` only; it must not change the delay rules or tests of story A (#43, #44).
  - A long provider `Retry-After` (up to 1 h) is respected: `next_submit_at` in the future keeps the scheduler away.
  - Known and accepted: if the worker is down for N minutes, about N/2 submit jobs pile up for one row; the first one to run stores the provider id and the others return at once.
- **Done when:** both test files are green, `./vendor/bin/sail artisan schedule:list` shows the command every minute, and `tests/Feature/Billing` and `tests/Feature/Webhook` are still green.
