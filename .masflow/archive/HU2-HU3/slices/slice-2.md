# Slice 2 — GenerationStatus, options, `generations` table and model   (HU2-HU3 · pixelforge · Domain + Persistence · risk: low)

Paths are under `/home/jarloyz/estudio/pixelforge-app/web`. Additive only: no existing behaviour changes. TDD: tests first.

- **Create/modify:**
  - `app/Domain/Generation/GenerationStatus.php` — string-backed enum `Queued='queued'`, `Processing='processing'`, `Succeeded='succeeded'`, `Failed='failed'`. `rank(): int` (0, 1, 2, 2), `isFinal(): bool`, `canTransitionTo(self $next): bool` (true only when `$next->rank() > $this->rank()`). Pure PHP. HU4 reuses it unchanged.
  - `app/Domain/Generation/GenerationOptions.php` — final class with constants only: `SIZES = ['1024x1024', '1536x1024', '1024x1536']`, `QUALITIES = ['low', 'medium', 'high']`, `MAX_PROMPT_CHARACTERS = 4000`, `MAX_REFERENCE_IMAGES = 4` (SPEC.md "Create a generation").
  - `database/migrations/<timestamp>_create_generations_table.php` — table `generations`:
    - `id` uuid primary (the local id: `Idempotency-Key` and `metadata.local_id`, DECISIONS #4)
    - `user_id` foreignId, constrained to `users`, `cascadeOnDelete()` (#48)
    - `status` string, default `queued`
    - `provider_id` string, nullable, unique (the `gen_` id)
    - `prompt` text; `size` string; `quality` string; `reference_images` json (list of URL strings, `[]` when none)
    - `estimate_min_nanodollars`, `estimate_max_nanodollars` bigInteger (user price, markup included)
    - `rates` json nullable (the provider's `rates` object, strings kept as received)
    - `error_code` string nullable; `error_message` text nullable
    - timestamps; index on (`user_id`, `created_at`)
    - No usage, cost, charge, image or `completed_at` column: HU4 adds them in its own migration.
  - `app/Infrastructure/Persistence/Generation.php` — Eloquent model, `HasUuids`, `HasFactory`; explicit `$fillable`; casts: `status` → `GenerationStatus`, `reference_images` → `array`, `rates` → `array`, both estimates → `integer`; `user(): BelongsTo`. No business methods.
  - `database/factories/GenerationFactory.php` — default state: a new user, `status` queued, prompt `A lighthouse at dawn`, size `1024x1024`, quality `medium`, `reference_images` `[]`, estimates `1` and `2`, everything else null. The model is outside `App\Models`, so wire the factory explicitly (`newFactory()` on the model and `$model` on the factory).
  - `tests/Unit/Domain/GenerationStatusTest.php` — `test_only_moves_to_a_higher_rank` (AC6; data provider with all 16 from/to pairs; the only `true` ones are queued→processing, queued→succeeded, queued→failed, processing→succeeded, processing→failed), `test_final_statuses` (succeeded and failed are final, the others are not).
  - `tests/Feature/Generation/GenerationModelTest.php` — `test_factory_creates_a_queued_generation_with_a_uuid_id` (id is a valid UUID string, `status` is the enum, `reference_images` is an array, estimates are ints), `test_provider_id_is_unique` (a second row with the same `provider_id` throws `QueryException`; two rows with null are allowed).
- **Read before editing:** `app/Models/User.php` and `database/factories/UserFactory.php` (factory style); `database/migrations/` (naming and style of the existing migrations).
- **Test infrastructure:** the unit test extends `PHPUnit\Framework\TestCase`. The feature test extends `Tests\TestCase` with `RefreshDatabase`; tests run on PostgreSQL (DECISIONS #19) through Sail.
- **Invariants & edge cases:**
  - Same rank never transitions (queued→queued, succeeded→failed and failed→succeeded are all false).
  - `HasUuids` fills the id on create; nothing else generates ids. The id is never taken from request input (`id` is not fillable).
  - The Domain enum and options import nothing from Laravel.
  - Do not add a `generations()` relation to `User` (HU5).
- **Done when:** both test files are green and `migrate:fresh` runs clean on PostgreSQL.
