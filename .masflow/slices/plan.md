# HU4-HU5 — Technical plan (DRAFT, not active)

Becomes §3 of the handoff when story B starts (after story A is merged). Story and AC: `story.md`. DECISIONS rows #52-#64: `decisions.md`. Specs: `slice-1.md` … `slice-5.md`, all in `/home/jarloyz/estudio/pixelforge-app/.masflow/next/HU4-HU5/`. Slices run one at a time.

**Approach:** One writer for provider results: the queued job `ApplyProviderUpdate` takes a provider generation snapshot (webhook `data.object` or `GET /v1/generations/{id}`), locks the row, applies `GenerationStatus::canTransitionTo` and, on `succeeded`, writes the result and both ledger rows in the same transaction (core_architecture §4.4, §4.5). The webhook controller only verifies (pure `WebhookSignature`, raw body, §4.6), inserts-or-ignores into the inbox and dispatches; its route is loaded outside the `web` group. The row is found by `metadata.local_id` first, so a webhook that beats the submit answer still lands (#4). The poller is a thin command over one use case and reuses the same job; a new `next_submit_at` column keeps it from doubling a submit chain that is only waiting.

### Slices
| # | Title | Layer | Executor | Depends on | Wave | Risk | AC | Files |
|---|---|---|---|---|---|---|---|---|
| 1 | Decisions, `webhook_events`, `ledger_entries`, generation result columns | Persistence | executor_laravel | — | 1 | high | AC3, AC6 (schema) | `../DECISIONS.md`, 3 migrations, `WebhookEvent`, `LedgerEntry`, `Generation`, `GenerationFactory`, `LedgerSchemaTest` |
| 2 | `ApplyProviderUpdate`: transition and charge | Application | executor_laravel | 1 | 2 | high | AC5-AC9, AC14 | `ApplyProviderUpdate`, `ApplyProviderUpdateTest` |
| 3 | Webhook endpoint: signature, inbox, fast answer | Infrastructure + Http | executor_laravel | 2 | 3 | high | AC1-AC8, AC14 | `WebhookSignature`, `PixelforgeWebhookController`, `routes/webhooks.php`, `bootstrap/app.php`, 2 test files |
| 4 | History page with live status | Http + UI | executor_laravel | 1 | 4 | high | AC10, AC11 | `GenerationController`, `routes/web.php`, `History.vue`, `AppSidebar.vue`, `HistoryTest`, `GenerateTest` |
| 5 | Scheduled poller for stuck generations | Application + Console | executor_laravel | 2 | 5 | high | AC12, AC13 | `PollStuckGenerations`, command, `routes/console.php`, `SubmitGeneration`, `PollStuckGenerationsTest`, `SubmitGenerationTest` |

Slices 1, 3, 4 and 5 are over the usual file cap (same agreement as story A: big slices); the extra files are a doc, route files and test edits.

### AC traceability
| AC | Slice | Test(s) |
|---|---|---|
| AC1 | 3 | `WebhookSignatureTest::test_rejects_invalid_headers`, `PixelforgeWebhookTest::test_bad_signature_returns_400_and_stores_nothing` |
| AC2 | 3 | `PixelforgeWebhookTest::test_old_or_future_timestamp_is_rejected` |
| AC3 | 1, 3 | `::test_valid_event_is_stored_answered_204_and_dispatched`, `::test_duplicate_event_returns_200_and_dispatches_nothing`, `::test_route_is_outside_the_web_group` |
| AC4 | 3 | `::test_ping_is_stored_and_dispatches_nothing` |
| AC5 | 2, 3 | `ApplyProviderUpdateTest::test_updates_never_leave_a_final_state`, `PixelforgeWebhookTest::test_processing_after_succeeded_changes_nothing` |
| AC6 | 1, 2, 3 | `LedgerSchemaTest::test_second_ledger_entry_of_the_same_type_for_a_generation_is_refused`, `ApplyProviderUpdateTest::test_applying_succeeded_twice_charges_once`, `PixelforgeWebhookTest::test_duplicate_webhook_charges_once` |
| AC7 | 2, 3 | `ApplyProviderUpdateTest::test_failed_stores_the_error_and_writes_no_ledger_entry`, `PixelforgeWebhookTest::test_failed_webhook_costs_nothing` |
| AC8 | 2, 3 | `PixelforgeWebhookTest::test_webhook_before_the_submit_returns_is_applied_and_submit_then_does_nothing` |
| AC9 | 2 | `ApplyProviderUpdateTest::test_cost_uses_the_rates_stored_on_the_generation`, `::test_succeeded_without_usable_usage_changes_nothing` |
| AC10 | 4 | `HistoryTest::test_lists_only_the_users_own_generations_newest_first`, `::test_guest_is_redirected_to_login` |
| AC11 | 4 | `HistoryTest::test_partial_reload_returns_only_generations` + check by hand (no frontend test runner) |
| AC12 | 5 | `PollStuckGenerationsTest::test_stuck_generation_is_polled_and_charged_once`, `::test_provider_error_on_one_row_does_not_stop_the_next` |
| AC13 | 5 | `::test_stuck_generation_without_provider_id_is_submitted_again_with_the_same_id` |
| AC14 | 2, 3 | `ApplyProviderUpdateTest::test_logs_no_prompt_and_no_snapshot`, `PixelforgeWebhookTest::test_logs_no_body_and_no_signature` |

Each slice spec lists the full test set; this table names the proving tests only.

### Pending Human confirmation (simplest option taken; DECISIONS rows written by slice 1)
1. #58 Ledger rows outlive a deleted user and generation (ids set null).
2. #59 Failed locally but succeeded at the provider: stays `failed`, no charge, no `provider_cost` (would not match `/v1/usage` for that one generation).
3. #61 Poller: 50 rows per run, never fails a row, never gives up.
4. #62 New column `next_submit_at`, with a small write added to story A's `SubmitGeneration`.
5. #63 History: last 50 without pagination; users see the charge only; money stays 9 decimals.
6. #64 After submit the user lands on History (changes one assertion of story A's `GenerateTest`).
7. No throttle on the webhook route (#52); `ApplyProviderUpdate` uses `$tries = 3`.

### Human tasks
- R4: before story close add `test_groups` in `masflow.config.json`: CAP-GEN-02 = `tests/Feature/Webhook` + `tests/Feature/Billing`; CAP-GEN-03 = `tests/Feature/History`.
- Local run needs `./vendor/bin/sail artisan queue:work` and `schedule:work`, plus a tunnel and the webhook URL set in the Pixelforge dashboard (PLAN.md §5 rows `[fail]`, `[duplicate]`, `[slow]`, resend).

### Risks & rollback
- Laravel 13 may name the `withRouting(then:)` hook differently → slice 3 checks `route:list` and the `gatherMiddleware()` test.
- Under the `sync` test queue a job exception surfaces in the webhook response → tests that only check the endpoint use `Queue::fake()`.
- A crash between the inbox insert and the dispatch leaves an unprocessed event; duplicates then answer 200 → the poller (slice 5) repairs it within about 3 minutes.
- Rollback: additive (2 new tables, 7 nullable columns, new classes and routes); the only edits to story A code are `store()`'s redirect and the `next_submit_at` write. Drop the branch.
