# Slice 3 — ImageProvider, `getPricing()`, SubmitGeneration job   (HU2-HU3 · pixelforge · Application + Infrastructure · risk: high)

Paths are under `/home/jarloyz/estudio/pixelforge-app/web`. TDD: tests first. core_architecture §4.3, §4.4, §4.7; DECISIONS #8, #14, #15, #29-#32, #37, #43, #44, #49.

- **Create/modify:**
  - `app/Application/ImageProvider.php` — interface: `createGeneration(array $parameters, string $idempotencyKey): array`, `getGeneration(string $id): array`, `getPricing(): array`; each `@throws PixelforgeError`.
  - `app/Infrastructure/Pixelforge/PixelforgeClient.php` — `implements ImageProvider`; new `getPricing(): array` = `GET {base_url}/pricing` with **no** `Authorization` header and no key check, same timeouts, no redirects, same error mapping and same "2xx must be a JSON object" rule. Existing methods keep their behaviour.
  - `app/Providers/AppServiceProvider.php` — `register()`: bind `ImageProvider::class` to `PixelforgeClient::class`.
  - `app/Application/SubmitGeneration.php` — queued job (`ShouldQueue`), `public int $tries = 1`. `__construct(public string $generationId, public int $attempt = 1)`; one public method `handle(ImageProvider $provider): void`. Constants: `MAX_ATTEMPTS = 5`, `MAX_WAIT_SECONDS = 120`, `CONCURRENCY_WAIT_LIMIT_SECONDS = 600`.
  - `tests/Feature/Pixelforge/PixelforgePricingTest.php` — `test_get_pricing_returns_the_decoded_body`, `test_get_pricing_sends_no_authorization_header` (AC13; also works with `services.pixelforge.key` set to null), `test_get_pricing_maps_503_to_overloaded`, `test_container_resolves_image_provider_to_the_client`.
  - `tests/Feature/Generation/SubmitGenerationTest.php` — see Tests.
- **Read before editing:** `app/Infrastructure/Pixelforge/PixelforgeClient.php` (whole); `app/Infrastructure/Pixelforge/Exceptions/*.php` (property names: `status`, `providerCode`, `retryAfter`); `tests/Feature/Pixelforge/` (fake style); `app/Infrastructure/Persistence/Generation.php`.
- **Job behaviour (`handle`):**
  1. Load the row. Missing, final status or `provider_id` already set: return without any request.
  2. Call `createGeneration` with key = row id and body exactly `prompt`, `size`, `quality`, `metadata => ['local_id' => id]`, plus `reference_images` only when the list is not empty. The body is built from the row only, so every retry is identical.
  3. Success with a non-empty string `id`: set `provider_id` and `rates` (only if `provider_id` is still null). Do **not** touch `status`: transitions belong to HU4's `ApplyProviderUpdate`. A 2xx without a string `id` is handled like rule 5.
  4. `ConcurrencyLimited`: if `now >= created_at + 600 s`, fail the row (`concurrency_wait_exceeded`); else `self::dispatch(id, same attempt)->delay(min(retryAfter ?? 5, 120))`.
  5. `Overloaded`, `RateLimited`, or plain `PixelforgeError` with `status` null or >= 500: if `attempt >= 5`, fail the row (`submit_attempts_exhausted`); else `self::dispatch(id, attempt + 1)->delay(min(max(retryAfter ?? 0, 2 ** attempt), 120))`.
  6. `DailyLimit`, `ContentPolicy`, `Validation`: fail the row with `error_code` = `providerCode`. Any other `PixelforgeError`: fail with `provider_rejected`.
  - Catch order: the typed subclasses before the plain `PixelforgeError`; `ConcurrencyLimited` has its own `catch` (#29).
  - Failing the row: inside `DB::transaction` with `lockForUpdate()`, only when `status->canTransitionTo(Failed)`; sets `status`, `error_code`, `error_message`.
  - `error_message` is written for the user and ends with "You were not charged." `ContentPolicy` and `Validation` use the provider message (already redacted by the client); the others use fixed texts.
  - Logging: `Log::warning` with `generation_id`, `attempt`, `status`, `providerCode` only. Never pass the exception, its message, its trace or the prompt to a log call, and never rethrow a `PixelforgeError`.
- **Tests (`SubmitGenerationTest`, one `Http::fake()` per test method, lessons R1; fake URL `https://pixelforge.test/v1/generations`):**
  - `test_sends_idempotency_key_and_local_id_and_stores_provider_id_and_rates` (AC8)
  - `test_omits_reference_images_when_there_are_none`
  - `test_503_then_success_uses_the_same_key_and_body` (AC9; one `Http::fakeSequence`, sync queue runs the re-dispatch inline; assert 2 requests with equal key and equal body)
  - `test_retry_waits_for_retry_after_or_backoff` (AC9; data provider: 503 `Retry-After: 2` attempt 1 → delay 2; 503 no header attempt 3 → 8; 429 `rate_limit_exceeded` `Retry-After: 30` → 30; `Retry-After: 9999` → 120; assert pushed job has `attempt + 1`)
  - `test_fails_readably_after_5_attempts` (AC9; job built with `attempt: 5`; row failed, nothing pushed)
  - `test_concurrency_limit_requeues_without_spending_an_attempt` (AC10; pushed with the same `attempt`, delay 5)
  - `test_concurrency_limit_fails_after_10_minutes` (AC10; `created_at` 11 minutes ago)
  - `test_transport_failure_is_retried` (fake throws `ConnectionException`)
  - `test_non_retryable_errors_fail_the_generation` (AC11; data provider: `daily_limit_exceeded` 429, `content_policy_violation` 400, `validation_failed` 422, `invalid_api_key` 401, `idempotency_key_reused` 409; row failed with a message, nothing pushed, exactly 1 request)
  - `test_does_nothing_when_final_or_already_submitted` (AC12; data provider; `Http::assertNothingSent()`)
  - `test_logs_no_prompt_and_no_exception` (AC12; `Log::spy()`; no logged message or context contains the prompt or a `Throwable`)
- **Test infrastructure:** `Tests\TestCase` + `RefreshDatabase`; rows from `Generation::factory()`. Delay tests use `Queue::fake()`, run `(new SubmitGeneration($id, $attempt))->handle(app(ImageProvider::class))` and read `$job->delay` and `$job->attempt` in `Queue::assertPushed`. Error body: `{"error":{"type":"...","code":"<code>","message":"..."}}` with a `Retry-After` header where needed. Success body: the 202 object in `docs/SPEC.md` lines 75-97.
- **Done when:** both test files and `tests/Feature/Pixelforge` + `tests/Unit/Pixelforge` are green.
