# Slice 1 — Decisions, `webhook_events`, `ledger_entries`, generation result columns   (HU4-HU5 · pixelforge · Persistence · risk: high)

Paths under `/home/jarloyz/estudio/pixelforge-app/web`. Additive: no existing behaviour changes. TDD. core_architecture §3 Storage, §4.1, §4.3; DECISIONS #1, #5, #6, #11.

- **Create/modify:**
  - `../DECISIONS.md` — append rows #52-#64 exactly as written in `/home/jarloyz/estudio/pixelforge-app/.masflow/next/HU4-HU5/decisions.md` (keep the "Pending Human confirmation" marks).
  - `database/migrations/<ts>_add_result_columns_to_generations_table.php` — all nullable: `image_url` text; `image_url_expires_at` timestamp; `usage` json; `cost_nanodollars` bigInteger; `charge_nanodollars` bigInteger; `completed_at` timestamp; `next_submit_at` timestamp. Index (`status`, `updated_at`).
  - `database/migrations/<ts>_create_webhook_events_table.php` — `id`; `event_id` string **unique**; `type` string; `payload` text (the raw body as received); `delivery_attempt` unsignedInteger nullable; `received_at` timestamp; `processed_at` timestamp nullable. No `timestamps()`.
  - `database/migrations/<ts>_create_ledger_entries_table.php` — `id`; `user_id` foreignId nullable → `users`, `nullOnDelete()`; `generation_id` uuid nullable, foreign → `generations.id`, `nullOnDelete()`; `type` string; `amount_nanodollars` bigInteger; `occurred_at` timestamp; `created_at` timestamp. **Unique (`generation_id`, `type`)**.
  - `app/Infrastructure/Persistence/WebhookEvent.php` — model, `$timestamps = false`, fillable = the columns, casts `received_at` / `processed_at` datetime, `delivery_attempt` integer.
  - `app/Infrastructure/Persistence/LedgerEntry.php` — model, `const UPDATED_AT = null`; constants `TYPE_CHARGE = 'charge'`, `TYPE_PROVIDER_COST = 'provider_cost'`; fillable = the columns; casts `amount_nanodollars` integer, `occurred_at` datetime.
  - `app/Infrastructure/Persistence/Generation.php` — add the 7 columns to `$fillable`, to the casts (`usage` array, both amounts integer, the three timestamps `immutable_datetime`) and to the `@property` docblock.
  - `database/factories/GenerationFactory.php` — states `submitted()` (`provider_id` = `gen_` + random, docs rates), `processing()` (submitted + status), `succeeded()` (docs usage, cost 305510000, charge 381887500, an `https://` image url, `completed_at`), `failed()` (error code and message, `completed_at`). States write no ledger rows.
  - `tests/Feature/Billing/LedgerSchemaTest.php` — tests below.
- **Tests:**
  - `test_second_ledger_entry_of_the_same_type_for_a_generation_is_refused` (`QueryException` on the unique index)
  - `test_charge_and_provider_cost_can_coexist`
  - `test_insert_or_ignore_keeps_one_webhook_event_per_event_id` (`insertOrIgnore` returns 1 then 0; one row)
  - `test_ledger_entries_survive_user_deletion` (rows stay, `user_id` and `generation_id` null, amounts intact)
  - `test_factory_states_cast_the_new_columns` (ints, arrays, dates)
- **Read before editing:** `database/migrations/*_create_generations_table.php` (style); `app/Infrastructure/Persistence/Generation.php`; `database/factories/GenerationFactory.php`.
- **Test infrastructure:** `Tests\TestCase` + `RefreshDatabase`, PostgreSQL through Sail (#19). Docs rates and usage: `/home/jarloyz/estudio/pixelforge-app/docs/SPEC.md` lines 115-127.
- **Invariants & edge cases:**
  - Amounts are `bigInteger` only: no decimal or float column, no float cast.
  - `generations.id` stays non-fillable.
  - No `charges` and no `generation_events` table (core_architecture §3).
  - The ledger and the inbox are append-only: no update or delete method on `LedgerEntry`; `WebhookEvent` only ever gets `processed_at` set (slice 2).
  - The `down()` of the first migration drops only the columns and index it added.
- **Done when:** the test file is green, `./vendor/bin/sail artisan migrate:fresh` is clean and `tests/Feature/Generation` is still green.
