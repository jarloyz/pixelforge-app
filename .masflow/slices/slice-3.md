# Slice 3 — Webhook endpoint: signature, inbox, fast answer   (HU4-HU5 · pixelforge · Infrastructure + Http · risk: high)

Paths under `/home/jarloyz/estudio/pixelforge-app/web`. TDD. core_architecture §4.2, §4.6, §4.10; SPEC.md lines 207-248; DECISIONS #5, #16, #52-#54.

- **Create/modify:**
  - `app/Infrastructure/Pixelforge/WebhookSignature.php` — final, pure PHP (no facade, no config): `public static function isValid(string $payload, string $header, string $secret, int $now): bool`. Header `t=<unix>,v1=<hex>`. False when `$secret === ''`; `t` missing or not digits only; `v1` missing or empty; `abs($now - $t) > 300`; or `hash_equals(hash_hmac('sha256', "{$t}.{$payload}", $secret), $v1)` is false. Never throws.
  - `app/Http/Controllers/PixelforgeWebhookController.php` — invokable, `__invoke(Request $request): Response`.
  - `routes/webhooks.php` — `POST webhooks/pixelforge` → the controller, name `webhooks.pixelforge`.
  - `bootstrap/app.php` — `withRouting(..., then: ...)` loads `routes/webhooks.php` with no middleware group.
  - `tests/Unit/Pixelforge/WebhookSignatureTest.php`, `tests/Feature/Webhook/PixelforgeWebhookTest.php`
- **Read before editing:** `bootstrap/app.php`; `phpunit.xml` (forced fake `PIXELFORGE_WEBHOOK_SECRET`); `app/Application/ApplyProviderUpdate.php`; `app/Infrastructure/Persistence/WebhookEvent.php`.
- **Controller, in order:**
  1. `$payload = $request->getContent()`. `WebhookSignature::isValid($payload, (string) $request->header('Pixelforge-Signature'), (string) config('services.pixelforge.webhook_secret'), now()->getTimestamp())` false: `response('Invalid signature.', 400)`; nothing decoded or stored.
  2. `json_decode($payload, true)` is not an array, or `id` / `type` are not non-empty strings: 400.
  3. `WebhookEvent::query()->insertOrIgnore(...)`: `event_id` and `type` from the body, `payload` = the raw body, `delivery_attempt` = header `Pixelforge-Delivery-Attempt` when digits only (else null), `received_at` = now. Returns 0: `response('', 200)` and stop.
  4. `type` starts with `generation.` and `data.object` is an array: `ApplyProviderUpdate::dispatch($event['data']['object'], $event['id'])`. Otherwise (`ping`, unknown type) nothing is dispatched.
  5. `response()->noContent()`.
- **Tests — `WebhookSignatureTest`** (`PHPUnit\Framework\TestCase`): `test_accepts_a_correctly_signed_body`; `test_rejects_invalid_headers` (data provider: empty, no `t`, no `v1`, `t=abc`, `t=-5`, signature of another body, another secret); `test_window_is_300_seconds_both_ways` (±300 true, ±301 false); `test_empty_secret_never_validates`.
- **Tests — `PixelforgeWebhookTest`** (at most one `Http::fake()` per method, lessons R1; a scenario that sends nothing to the provider ends with `Http::assertNothingSent()`):
  - `test_valid_event_is_stored_answered_204_and_dispatched` (AC3; `Queue::fake()`; row has raw payload, type, delivery attempt; job pushed with snapshot and event id)
  - `test_bad_signature_returns_400_and_stores_nothing` (AC1; data provider: missing header, wrong secret, body changed after signing, configured secret `''`, configured secret null)
  - `test_old_or_future_timestamp_is_rejected` (AC2; now ∓ 301 → 400 and 0 rows)
  - `test_signed_body_that_is_not_an_event_returns_400` (AC1; `[1,2]`, `"x"`, object without `id`)
  - `test_duplicate_event_returns_200_and_dispatches_nothing` (AC3; 1 row, 1 push)
  - `test_ping_is_stored_and_dispatches_nothing` (AC4)
  - `test_event_id_and_type_come_from_the_body_not_the_headers`
  - `test_route_is_outside_the_web_group` (AC3; `gatherMiddleware()` of the named route has no `web`; a POST with no cookie gets 204 and no session cookie)
  - `test_request_submit_and_webhook_succeeded_charge_exactly_once` (AC6; one `Http::fake()` for `/v1/pricing` and `POST /v1/generations`; `POST /generations` as a user, then the signed `generation.succeeded`: 1 `charge` + 1 `provider_cost`)
  - `test_duplicate_webhook_charges_once` (AC6; same event twice → 204, 200; same snapshot under a new event id → 204; still 2 ledger rows)
  - `test_processing_after_succeeded_changes_nothing` (AC5; event stored, row and ledger unchanged)
  - `test_webhook_before_the_submit_returns_is_applied_and_submit_then_does_nothing` (AC8; row without provider id; signed succeeded; then `SubmitGeneration::handle`; nothing sent; one charge)
  - `test_failed_webhook_costs_nothing` (AC7; 0 ledger rows, readable `error_message`)
  - `test_logs_no_body_and_no_signature` (AC14; `Log::spy()`)
- **Test infrastructure:** `Tests\TestCase` + `RefreshDatabase`; the test queue is `sync`, so the job runs inline unless `Queue::fake()`. Private helper `postSigned(array $event, ?int $timestamp = null, ?string $secret = null, array $headers = []): TestResponse`: `json_encode` once, sign `"{$t}.{$body}"` with `config('services.pixelforge.webhook_secret')`, send that same string with `$this->call('POST', '/webhooks/pixelforge', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_PIXELFORGE_SIGNATURE' => "t={$t},v1={$sig}"], $body)`. Event: `/home/jarloyz/estudio/pixelforge-app/docs/SPEC.md` lines 207-219; snapshot: lines 104-131 with `metadata.local_id` = the row id. Pricing fixture and 202 body: copy the style of `tests/Feature/Generation/GenerateTest.php` and `SubmitGenerationTest.php` (base URL `https://pixelforge.test/v1`).
- **Invariants & edge cases:**
  - The secret is read only here, through `config()`. No secret literal and no `whsec_` string in code or tests.
  - The controller never touches `generations` or the ledger and has no `try/catch` around the dispatch.
  - Event id and type never come from headers (they are not signed).
- **Done when:** both test files are green and `./vendor/bin/sail artisan route:list --path=webhooks` shows the route without `web`.
