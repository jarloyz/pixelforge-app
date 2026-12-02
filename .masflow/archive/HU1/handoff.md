---
masflow: 1
story: HU1
title: Pixelforge config and client
capability: CAP-PROVIDER-01
track: full
phase: 6
status: complete
current_slice: null
next_agent: documenter
next_task: Asignar track a IDEA-1 (interfaz ImageProvider) e IDEA-2 (endpoints pricing/usage/list) para archivar HU1
updated_by: masflow
updated_at: 2026-12-01
---
# MAS-Flow Handoff

> Single source of truth for the CURRENT story. The front matter and the Execution Log are written only by the orchestrator, through `masflow.py log`.
> Keep it small (`masflow.py check` enforces the budgets): slice specs live in `slices/slice-<id>.md`, detail lives in the agents' results.
> `masflow.py archive-story` moves this file and `slices/` to `archive/<story>/` and resets it to this template.

## 1. User Story

**HU1 — Pixelforge config and client** · Track: `full` · Capability: `CAP-PROVIDER-01` · Option: `A — Cliente concreto mínimo`

- **As a** developer of the generation stories (HU3–HU5) **I want** a configured Pixelforge client that creates and retrieves generations and turns every provider failure into a typed exception **so that** callers can branch per error case (wait, re-queue, fail visibly) without parsing HTTP responses.

Entry point of every AC: a PHPUnit test that reads `config()` or calls the client under `Http::fake()`. Spec: docs/SPEC.md "Authentication", "Errors", "Rate limits and quotas", "Idempotency", "Create a generation", "Retrieve a generation".

### Acceptance Criteria
- **AC1** — Given `PIXELFORGE_API_KEY`, `PIXELFORGE_WEBHOOK_SECRET` and `PIXELFORGE_BASE_URL` are set When `services.pixelforge` is read Then `key`, `webhook_secret` and `base_url` hold those values; And `web/.env.example` lists the three names with no real secret.
- **AC2** — Given `PIXELFORGE_BASE_URL` is not set When `services.pixelforge.base_url` is read Then it is the public base URL given in docs/SPEC.md.
- **AC3** — Given a faked 202 with a generation object When the client creates a generation with parameters and an idempotency key Then exactly one `POST {base_url}/generations` is sent, with `Authorization: Bearer <key>`, the `Idempotency-Key` header equal to the given key and the parameters unchanged as JSON body; And the decoded JSON array is returned as-is.
- **AC4** — Given a faked 200 with a generation object When the client retrieves a generation by id Then exactly one `GET {base_url}/generations/{id}` is sent with the bearer key; And the decoded JSON array is returned as-is.
- **AC5** — Given a response whose `rates` are decimal strings (e.g. `"12.50"`) When the client returns it Then each rate is still the identical PHP string, never a float.
- **AC6** — Given a 429 `rate_limit_exceeded` When the client is called Then `RateLimited` is thrown with `retryAfter` = the `Retry-After` header as integer seconds (`7` → 7), or null when it is missing or not an integer (no default).
- **AC7** — Given a 429 `concurrency_limit_exceeded` When the client is called Then `ConcurrencyLimited` is thrown, not a `RateLimited`, with `retryAfter` by the AC6 rule (`5` → 5).
- **AC8** — Given a 429 with code `daily_limit_exceeded` When the client is called Then `DailyLimit` is thrown.
- **AC9** — Given a 503 `overloaded` When the client is called Then `Overloaded` is thrown with `retryAfter` by the AC6 rule (`2` → 2).
- **AC10** — Given a 422 `validation_failed` When the client is called Then `Validation` is thrown exposing the body's `param` and `errors`; Given a 400 `content_policy_violation` Then `ContentPolicy` is thrown.
- **AC11** — Given any typed exception of AC6–AC10 When it is caught Then it is an instance of `PixelforgeError` and exposes the HTTP status, the provider `code` and the provider `message`.
- **AC12** — Given a 401 `invalid_api_key`, a 404 `not_found`, a 409 `idempotency_key_reused`, an unknown `code`, or a 5xx other than `overloaded` (including a non-JSON body) When the client is called Then a plain `PixelforgeError` (none of the six typed classes) is thrown, with the status and whatever code and message the body had.
- **AC13** — Given a connection failure or a timeout When the client is called Then a `PixelforgeError` is thrown, not a framework exception.
- **AC14** — Given any failure of AC6–AC13 When the client is called Then exactly one HTTP request was sent (the client never retries).
- **AC15** — Given any exception thrown by the client When its message is read Then it does not contain the configured API key; And the client writes no log line containing it.
- **AC16** — Given the repository after the first slice When `DECISIONS.md` is read Then row #19 records PostgreSQL 18 (Sail `pgsql`) for the app and the test suite, with its reason; And rows record the HU1 choices below that are new.

### Technical Constraints
- Concrete `PixelforgeClient` in `app/Infrastructure/Pixelforge`, built on Laravel `Http::`; no `ImageProvider` interface and no container binding in this story (core_architecture.md §3: no interface without a second implementation or test seam; it enters in HU3).
- Branch on the error `code`, never on the status alone: three errors share 429 (core_architecture.md §4.7).
- Timeouts fixed in the client: 5 s connect, 15 s response. No retries in the client (DECISIONS.md #8: retries belong to the job).
- The client returns decoded arrays; rates stay decimal strings, no `float` (core_architecture.md §4.1).
- Secrets only in `.env`, read through `config/services.php`; never in code, tests, logs or fixtures; tests use a fake key (core_architecture.md §4.10). No `.env` file is read or committed.
- Tests are PHPUnit classes, written first, with `Http::fake()`; no test calls Pixelforge (core_architecture.md §2, §4.2).
- Plain, explicit code; no new package (core_architecture.md §2, §4.9).
- New choices are recorded in `../DECISIONS.md` in the slice that makes them (core_architecture.md §4.11): #19 PostgreSQL in the first slice; endpoints covered; `ConcurrencyLimited` separate from `RateLimited`; `PixelforgeError` base and no classes for 401/404/409; array return; env names and `base_url` default; fixed timeouts and no client retry; nullable-int `retryAfter` rule (429s and `Overloaded`); `Validation` `param`/`errors`.

### Out of Scope
- `ImageProvider` interface and container binding (HU3).
- Webhook signature verifier (HU4).
- `GET /v1/pricing` (HU2/HU3), `GET /v1/usage` (HU7), `GET /v1/generations` list.
- Scaffolding, money maths, jobs, retries and backoff, migrations, models, routes, UI.

## 2. Research Pointers
_Persisted by the orchestrator from `researcher` results (Phase 2): path, lines, one-line why._

`W` = `/home/jarloyz/estudio/pixelforge-app/web`, `R` = `/home/jarloyz/estudio/pixelforge-app`, `HC` = `W/vendor/laravel/framework/src/Illuminate/Http/Client`.

**Config and tooling**
- `W/config/services.php:17-38` — target for `services.pixelforge`; entries postmark/resend/ses/slack, array closes at 38; `:28` is the only `env()` with a default.
- `W/.env.example:1-66` — no `PIXELFORGE_*`; groups split by blank lines, no section headers; empty-value placeholders at `:59-63` (AWS).
- `W/composer.json:31-42` — PSR-4 `App\` → `app/`, `Tests\` → `tests/`; `:71-76` `composer test` = config:clear, pint --test, phpstan, artisan test; `:46` `setup` copies `.env.example` to `.env`.
- `W/phpunit.xml:7-33` — suites Unit/Feature; env overrides (DB_DATABASE=testing, QUEUE sync, CACHE array); DB_CONNECTION not overridden.
- `W/compose.yaml:4,27,37` — PHP 8.5 runtime; `postgres:18-alpine`; testing DB created by mounted SQL.
- `W/pint.json:2` — preset `laravel`. `W/phpstan.neon:6-13` — level 7 on app/, config/, routes/, database/; tests/ not analysed.
- `R/.gitignore:6-9`, `W/.gitignore:15-17` — `.env` ignored, `.env.example` tracked.
- `W/.github/workflows/tests.yml:22-38` — `composer setup` then `composer ci:check`; no PIXELFORGE vars, no pgsql service (warning).
- `R/DECISIONS.md:5-25` — last row #18 at line 25; #19 does not exist.

**Tests**
- `W/tests/TestCase.php:8-16` — base class, no Http helpers.
- `W/tests/Feature/DashboardTest.php:3-26` — style to copy: `class X extends TestCase`, `public function test_snake_case()`.
- `W/tests/Unit/ExampleTest.php:3-16` — only Unit test. No `Http::fake()` or `preventStrayRequests()` anywhere yet.

**Laravel HTTP client (verified in vendor)**
- `HC/PendingRequest.php:433,455,471,538` — acceptJson, withHeaders, withHeader, withToken (sensitive param); `:643-661` timeout / connectTimeout (seconds); `:864,918` get / post; `:1283,2136,2168` transport failures become ConnectionException.
- `HC/ConnectionException.php:5-8`, `HC/RequestException.php:7-50`, `HC/HttpClientException.php:7-10` — exception hierarchy.
- `HC/Response.php:94,107,180,200,230,250` — body, json, header, status, successful, failed.
- `HC/Factory.php:187,304-312,320,331-346` — response(), failedConnection(), sequence(), fake(); `:428,496,545,559` preventStrayRequests, assertSent, assertNothingSent, assertSentCount.

**Docs**
- `R/docs/SPEC.md:54` — base URL `https://pixelforge.promptedit.dev/v1`, bearer auth; `:55-64` error body (`error.type/code/message`, `param`+`errors` only on validation); `:65` code table, Retry-After (integer seconds; none stated for daily_limit_exceeded), Idempotency-Key rules; `:65-97` create request/202 response; `:97` retrieve; `:104-134` generation object, rates as strings.
- `R/docs/ARCHITECTURE.md:13,16-17` — TDD with Http::fake; ImageProvider named at boundary, no interface without test seam; `:39-41,46` Infrastructure/Pixelforge; `:87-102` test layout.

**Absent (verified):** `W/app/Infrastructure`, `W/app/Domain`, `W/app/Application`, `W/.env.testing`, any Pixelforge code.

## 3. Technical Plan
**Approach:** one concrete `PixelforgeClient` (no constructor, no interface, no binding; core_architecture §3) reads `services.pixelforge` at call time and exposes `createGeneration` / `getGeneration`. One private place builds the request, one sends it, one turns a non-2xx `Response` into an exception; slice 3 hardens them against hostile input and slice 6 only adds a `match` on the provider `code` (§4.7). The seven exception classes are plain data carriers. Tests first, `Http::fake()` only (§4.2), fake key only (§4.10); every new choice becomes a `../DECISIONS.md` row in the slice that implements it (§4.11).

**Human contract decisions (2026-12-01, binding):**
- D-a `validation_failed` with `param`/`errors` missing or of the wrong type is still `Validation`: `param` null, `errors` [].
- D-b `Retry-After` is an int only when `ctype_digit` (`'7'`→7, `'0'`→0); anything else → null. Applies to `RateLimited`, `ConcurrencyLimited`, `Overloaded`.
- D-c `Http::preventStrayRequests()` only in `setUp()` of `PixelforgeClientTest`, not in `tests/TestCase.php`.
- D-d `PixelforgeError` exposes `?int` status (null on connection failure/timeout) and `?string` provider code (null when absent or body not JSON); message = provider message, else a fixed client text; never the framework exception's text.
- D-e a 2xx body must be a JSON object: if the raw body, trimmed, does not start with `{` or does not decode to an array → plain `PixelforgeError` with the status, code null. `[]` and `[1,2]` throw; `{}` returns `[]`.
- D-f `.env.example`: `PIXELFORGE_API_KEY=` and `PIXELFORGE_WEBHOOK_SECRET=` empty, `PIXELFORGE_BASE_URL=` the public URL of docs/SPEC.md:54.
- D-g CI workflow without a pgsql service: out of HU1 (§5); no slice, no row.
- D-h no `$previous` exception is chained (cost accepted: the exact cURL cause is lost); the configured key is replaced by `[redacted]` in provider messages.
- D-i redirects are disabled (`withoutRedirecting()`): a 3xx is a non-2xx → `PixelforgeError` with that status. `withoutVerifying()` and any `verify` option are never used.
- D-j `getGeneration` rejects the ids `''`, `'.'` and `'..'` with `PixelforgeError` before sending anything.
- D-k an unset API key (null or `''`) fails fast: plain `PixelforgeError` with a fixed client text, status and code null, thrown before anything is sent; no request leaves the server.

**Architect notes for the Human's diff review (forced by the language/HTTP layer, not new product choices):**
- N1 The provider code is the public readonly property `providerCode`, not `code`: PHP's `Exception::$code` is an untyped int property that cannot be redeclared as `?string`, and `getCode()` is final.
- N2 The key is read only in the request builder, which holds the D-k check, and in the redaction step (RC1); redaction runs only when the key is a non-empty string (RC3). The D-k text `'Pixelforge API key is not configured'` is the architect's proposed wording: confirm it in the diff review.
- N3 Transport: `ConnectionException`, `HttpClientException` and Guzzle `TransferException` become `PixelforgeError`; never `\Throwable`, which would swallow `StrayRequestException`.
- N4 No `#[Group]` attribute (guard F5): `masflow.py related-tests --group` reads only `projects[].test_groups`. HU1 test files: `tests/Feature/Pixelforge/PixelforgeConfigTest.php`, `tests/Feature/Pixelforge/PixelforgeClientTest.php`, `tests/Unit/Pixelforge/RetryAfterErrorsTest.php`, `tests/Unit/Pixelforge/RequestErrorsTest.php`. Once they exist the Human adds `"test_groups": {"CAP-PROVIDER-01": ["tests/Feature/Pixelforge", "tests/Unit/Pixelforge"]}` to `masflow.config.json`.
- N5 `'007'` → 7. PSR-7 strips whitespace around a header value, so a padded value cannot be faked; the client adds no `trim()`.
- N6 DECISIONS #19: slice 1 carries the wording the Human approved, verbatim.

### Slices
All paths under `/home/jarloyz/estudio/pixelforge-app/web` (`W`); `../DECISIONS.md` = `/home/jarloyz/estudio/pixelforge-app/DECISIONS.md`.

| # | Title | Project | Layer | Executor | Depends on | Wave | Risk | AC | Status | Branch | Retries |
|---|---|---|---|---|---|---|---|---|---|---|---|
| 1 | Pixelforge config and env template | pixelforge | config | executor_laravel | — | 1 | high | AC1, AC2, AC16 | closed | masflow/HU1 | 0 |
| 2 | Client core: create, get, base error | pixelforge | infrastructure | executor_laravel | 1 | 2 | high | AC3, AC4, AC5, AC12-AC16 | closed | masflow/HU1 | 1 |
| 3 | Client hardening: malformed errors, transport, redirects, id, unset key | pixelforge | infrastructure | executor_laravel | 2 | 3 | high | AC12-AC16 | closed | masflow/HU1 | 0 |
| 4 | Retry-After error classes | pixelforge | infrastructure | executor_laravel | 3 | 4 | low | AC7, AC11, AC16 | closed | masflow/HU1 | 0 |
| 5 | Request error classes | pixelforge | infrastructure | executor_laravel | 4 | 5 | low | AC10, AC11, AC16 | closed | masflow/HU1 | 0 |
| 6 | Map provider errors by code | pixelforge | infrastructure | executor_laravel | 5 | 6 | high | AC6-AC11, AC14, AC15, AC16 | closed | masflow/HU1 | 0 |
| fix-1 | Human review fixes: empty idempotency key guard, redundant catch, send() comment | pixelforge | infrastructure | executor_laravel | 6 | 7 | high | AC3, AC13, AC16 | closed | masflow/HU1 | 0 |

Files: listed in each slice spec (1, 2: four; 3, 6: three; 4, 5: five). `../DECISIONS.md` rows: slice 1 #19-#20, 2 #21-#25, 3 #26-#28, 4 #29, 5 #30, 6 #31-#33.

Waves: every slice appends to `../DECISIONS.md`, so each has its own wave. Guard F3: slices 4 and 5 are sequential and each writes its own row; they hold 5 files under the low-risk additive merge rule (three new classes, their unit test, one row; no existing behaviour changes).

Risk: 1 is high (its test touches env secrets; security RC5). 2 and 3 are high (parse external input, handle the API key). 6 is high (maps provider errors by `code`, a contract HU3's job consumes). 4 and 5 stay low (additive carriers nothing uses yet); guard F2: their six `Exceptions/*.php` files are added to the `code_audit` input of slice 6.

### AC Traceability
`CT` = `PixelforgeClientTest`, `CF` = `PixelforgeConfigTest`, `RA` = `RetryAfterErrorsTest`, `RQ` = `RequestErrorsTest`.

| AC | Slice | Test(s) |
|---|---|---|
| AC1 | 1 | `CF::test_config_reads_the_three_env_variables`, `CF::test_env_example_lists_the_three_names_without_secrets` |
| AC2 | 1 | `CF::test_base_url_defaults_to_the_public_url_when_unset` |
| AC3 | 2 | `CT::test_create_generation_posts_parameters_with_bearer_and_idempotency_key`, `CT::test_create_generation_returns_the_decoded_body_unchanged` |
| AC4 | 2 | `CT::test_get_generation_sends_one_get_with_bearer` |
| AC5 | 2 | `CT::test_rates_stay_decimal_strings` |
| AC6 | 6 | `CT::test_rate_limit_exceeded_throws_rate_limited_with_retry_after`, `CT::test_retry_after_is_an_integer_only_when_digits_only`, `CT::test_huge_retry_after_is_a_positive_integer` |
| AC7 | 6 (4) | `CT::test_concurrency_limit_exceeded_throws_concurrency_limited`, `RA::test_classes_do_not_extend_each_other` |
| AC8 | 6 | `CT::test_daily_limit_exceeded_throws_daily_limit` |
| AC9 | 6 | `CT::test_overloaded_throws_overloaded_with_retry_after` |
| AC10 | 6 (5) | `CT::test_validation_failed_exposes_param_and_errors`, `CT::test_validation_failed_without_param_or_errors_uses_defaults`, `CT::test_content_policy_violation_throws_content_policy`, `RQ::test_validation_exposes_param_and_errors` |
| AC11 | 4, 5, 6 | `RA::test_each_is_a_pixelforge_error_exposing_status_code_and_message`, `RQ::test_each_is_a_pixelforge_error_exposing_status_code_and_message`, `CT::test_typed_errors_expose_status_code_and_message` |
| AC12 | 2, 3 | `CT::test_unmapped_code_throws_a_plain_pixelforge_error`, `CT::test_success_with_non_object_body_throws_a_plain_pixelforge_error` (2); `CT::test_non_json_error_body_gives_null_code_and_fixed_message`, `CT::test_error_body_of_any_json_shape_gives_a_plain_pixelforge_error` (3) |
| AC13 | 2, 3 | `CT::test_connection_failure_throws_a_pixelforge_error` (2); `CT::test_timeout_throws_a_pixelforge_error_with_the_fixed_message`, `CT::test_other_transport_exceptions_throw_a_pixelforge_error` (3) |
| AC14 | 2, 3, 6 | `CT::test_failures_send_exactly_one_request` (2), `CT::test_redirects_are_not_followed` (3), `CT::test_typed_failures_send_exactly_one_request` (6) |
| AC15 | 2, 3, 6 | `CT::test_exception_message_never_contains_the_api_key`, `CT::test_exception_trace_never_contains_the_api_key` (2); `CT::test_missing_api_key_still_throws_a_pixelforge_error`, `CT::test_client_writes_no_log_line` (3); `CT::test_typed_error_message_never_contains_the_api_key` (6) |
| AC16 | 1-6 | `../DECISIONS.md` rows #19-#33 (document check in each slice's Done-when; no PHPUnit test) |

No AC: D-e `CT::test_success_with_empty_object_returns_an_empty_array`, `CT::test_get_generation_encodes_the_id_in_the_path`, `CT::test_requests_use_fixed_timeouts` (2); D-j `CT::test_get_generation_rejects_unusable_ids`, F6 `CT::test_base_url_trailing_slash_is_ignored`, `CT::test_stray_request_exception_is_not_converted` (3); D-a `RQ::test_validation_accepts_null_param_and_empty_errors` (5); `CT::test_errors_are_chosen_by_code_not_by_status` (6). `Accept` is asserted in the first AC3 test. D-k is proven by the slice 3 AC15 test.

### Risks & Rollback
- A developer `.env` holding a real key leaks into tests → `PixelforgeClientTest::setUp()` overwrites `services.pixelforge.*` with fake values and enables `preventStrayRequests()`; `PixelforgeConfigTest` controls the env sources itself, restores them and compares values only with `assertTrue(... === ...)` and a fixed message, so a failure cannot print a real value.
- `Http::fake()` details not verified by the architect (failed connections in `assertSentCount`, Guzzle options in the fake closure, `Env` read order) → each spec names the fallback; a named test that cannot work is reported as a deviation, never dropped.
- Slices 4-5 leave classes unused until slice 6 → accepted inside the story branch; the story merges only with slice 6.
- Residual risks accepted by the security threat model (copy to §5 at story close):
  - `base_url` is not scheme-checked.
  - Redaction is exact-match only.
  - `Validation` `param`/`errors` and `providerCode` are passed through unredacted and unbounded → HU3/HU5 must truncate and escape.
  - Response size is unbounded.
  - A huge `Retry-After` is not capped (it saturates at `PHP_INT_MAX`) → HU3's job caps its wait (DECISIONS #8, #14).
  - `preventStrayRequests()` is limited to the client test class and `phpunit.xml` sets no fake `PIXELFORGE_*` values → close before HU3.
- An empty PHP array inside the parameters (e.g. `metadata`) is encoded as `[]`, not `{}` → the caller's concern in HU3; the client sends parameters unchanged (AC3).
- Rollback: every slice is additive (new files, one config entry, env template lines, DECISIONS rows); reverting the slice commit restores the previous state. No migration, no route.

## 4. Execution Log
_Append-only, one short line per result, written by `masflow.py log`: `- <date> <agent[:mode]> <status> — <summary>`._
- 2026-12-01 researcher:survey success — survey: web/ is stock Laravel 13 Vue starter kit, 3 capabilities mapped, no Pixelforge code
- 2026-12-01 researcher:survey success — survey: documented product mapped, 8 planned capabilities, 12 doc gaps/inconsistencies
- 2026-12-01 documenter:map success — map: product/repository/functional maps written, 14 capabilities (7 live, 8 planned... HU1-HU8 caps set on board), 2 Inbox cards MAP-1/MAP-2, 13 doc gaps reported
- 2026-12-01 masflow needs_human — HU1 start blocked: hygiene red, no hygiene_baseline.json and no board_snapshot.json (0 findings in every row)
- 2026-12-01 human success — hygiene baseline accepted by the Human; hygiene green; HU1 starts
- 2026-12-01 planner needs_human — planner Step 1: HU1 track full, 3 options (A minimal client recommended, B +ImageProvider, C +pricing+verifier), 8 open decisions for the Human incl. missing ConcurrencyLimited error
- 2026-12-01 human success — Human chose option A; create+get endpoints; ConcurrencyLimited own exception; base PixelforgeError; array return; base_url default = spec URL; timeouts 5s/15s fixed; DECISIONS #19 PostgreSQL in slice 1
- 2026-12-01 planner warnings — planner Step 2: HU1 §1 written, option A, 16 ACs, 3 Inbox cards (IDEA-1..3); 3 open questions for Human (Retry-After missing, Overloaded retryAfter, Validation param/errors)
- 2026-12-01 human success — Human: retryAfter is ?int, null when Retry-After missing/not integer; Overloaded carries retryAfter like the 429s; Validation exposes provider param and errors
- 2026-12-01 planner success — planner amend: HU1 §1 AC6/AC7/AC9/AC10 tightened (retryAfter ?int incl. Overloaded, Validation param/errors), no new ACs, DECISIONS constraint extended
- 2026-12-01 researcher success — researcher story HU1: 47 pointers; no Pixelforge code, no PIXELFORGE keys, DECISIONS last row #18 (line 25); .env not read; warning: CI tests.yml has no pgsql service
- 2026-12-01 architect needs_human — HU1 §3 not written: 5 open contract choices (Validation missing param/errors, Retry-After integer rule, preventStrayRequests scope, PixelforgeError null fields, 2xx non-JSON body)
- 2026-12-01 human success — Human: Validation param null/errors [] when absent; Retry-After digits only ('0' is 0); preventStrayRequests only in client test; PixelforgeError ?int status/?string code + fixed msg; 2xx non-JSON → PixelforgeE…
- 2026-12-01 architect success — HU1 §3 + 5 slice specs: waves 1/2/3(3,4)/4, high-risk 2 and 5, AC1-AC16 traced, DECISIONS #19-#28 assigned; 4 review notes (providerCode, redaction, Retry-After edges, #19 reason); budgets unmeasured
- 2026-12-01 architect success — HU1 plan revision: slice-2 ~5.5 KB and slice-5 ~5.3 KB (estimated, re-run check); slice-1 #19 = Human-approved wording; N4 rewritten; design unchanged
- 2026-12-01 guard:plan_review rejected — plan_review HU1 rejected: 1 critical (slice-2 returns top-level JSON list vs D-e, needs Human), 6 warnings (risk 3-4, rows late, #23 wording, test_groups missing, 2 untested behaviours, #19 unverif…
- 2026-12-01 security:threat_model rejected — HU1 threat_model rejected: 5 required controls (RC1-RC4 slice 2: key out of trace args, wrong-type error bodies, empty-key redaction, no redirects; RC5 slice 1: non-printing asserts, Risk high)…
- 2026-12-01 human success — Human: 2xx body must be a JSON object (raw body starts with '{'), lists throw PixelforgeError, '{}' returns []; no $previous chained (kept, named in DECISIONS #23)
- 2026-12-01 human success — Human: client disables redirects (withoutRedirecting, 3xx → PixelforgeError); getGeneration rejects id '', '.' and '..' with PixelforgeError before sending; both recorded in DECISIONS
- 2026-12-01 architect success — HU1 plan rev 1: 6 slices, waves 1-6, high-risk 1/2/3/6, all guard+security findings applied, DECISIONS #19-#32, AC1-AC16 traced; budgets estimated (§3 ~10.3 KB, slice-2 ~5.6 KB), run check
- 2026-12-01 security:threat_model warnings — HU1 threat_model rev 1 approved (warnings): RC1-RC5 + id guard + transport catch each have a slice and test; 3 vendor facts confirmed by reading; (a)-(d) ok; 1 warning: no RC1 trace test on typ…
- 2026-12-01 guard:plan_review needs_human — plan_review HU1 rev 1: F1-F8 resolved, budgets OK, points a/c/d/e accepted; needs_human on (b) unset key -> empty bearer (no DECISIONS row); 1 more warning (Why of #22/#25), 4 info
- 2026-12-01 human success — Human: unset API key → client throws PixelforgeError before sending (fail fast); Why #22 = short limits free the queue worker, retries belong to the job; Why #25 = guard lives with the only Pixelforge caller, g…
- 2026-12-01 architect success — HU1 plan rev 2: D-k unset key fails fast (+DECISIONS #28), Why of #22/#25 verbatim, slice 6 typed-error trace test, slice 3 fallback removed; rows now #19-#33 (4: #29, 5: #30, 6: #31-#33); budgets estimated…
- 2026-12-01 guard:plan_review success — plan_review HU1 rev 2 approved: W1 (D-k fail fast, row #28) and W2 (Why #22/#25 verbatim) resolved, rows #19-#33 consistent, traceability and budgets OK; 3 info (No-AC list, row order, #21 Why)
- 2026-12-01 human needs_human — Human: scaffold not committed on main yet; branch masflow/HU1 not created, slice 1 not started
- 2026-12-01 human success — Human re-ran /masflow next after the pending instruction to commit the scaffold on main; proceeding to create-branch and slice 1
- 2026-12-01 masflow:create_branch needs_human — pixelforge: working tree has uncommitted changes to tracked files in web; commit or move them before starting the story
- 2026-12-01 masflow needs_human — create-branch stopped: .masflow/events.jsonl and .masflow/handoff.md have uncommitted changes (written by the orchestrator's own log calls after the Human's commit)
- 2026-12-01 masflow:create_branch success — pixelforge: branch masflow/HU1 checked out
- 2026-12-01 human success — Human committed MAS-Flow state on main; branch masflow/HU1 created; slice 1 starts
- 2026-12-01 executor_laravel success — slice 1: 4 files edited, 3 tests written, self-check green (3 passed, pint pass); no deviations, no extra files
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice 1: commit 429b2ec (4 files)
- 2026-12-01 masflow:checks success — slice 1: pixelforge: 1 slice checks passed
- 2026-12-01 human success — Human approved the slice 1 commit (429b2ec); checks green; guard code_audit next (Risk: high)
- 2026-12-01 guard:code_audit success — slice 1: guard code_audit success, 4 files read, 0 findings
- 2026-12-01 executor_laravel success — slice 2: 4 files edited, 14 test methods (25 cases) written, green; pint+phpstan clean; DECISIONS #21-#25; deviations: 1 extra test, one-request test uses Http::recorded() delta
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice 2: commit b058664 (4 files)
- 2026-12-01 masflow:checks success — slice 2: pixelforge: 1 slice checks passed
- 2026-12-01 human success — Human approved the slice 2 commit (b058664); checks green; guard code_audit next (Risk: high)
- 2026-12-01 guard:code_audit rejected — slice 2 rejected: 3 tests (one-request, message, trace) never reach their 2nd scenario because a later Http::fake('*') is ignored; client, exception and DECISIONS sound
- 2026-12-01 executor_laravel success — slice 2 retry 1: PixelforgeClientTest fixed with data providers (independent fakes), 29 tests green, pint pass; no production code changed
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice 2: commit 2e4ec3b (1 files)
- 2026-12-01 masflow:checks success — slice 2: pixelforge: 1 slice checks passed
- 2026-12-01 human success — Human approved the slice 2 fix commit (2e4ec3b); checks green; guard re-audit next
- 2026-12-01 guard:code_audit success — slice 2 re-audit approved (b058664..2e4ec3b): one fake per scenario, AC13-AC15 tests can now fail, spec test names intact
- 2026-12-01 executor_laravel success — slice 3: 3 files edited, 10 tests written (9 provider rows added), 49/49 green, Pint+PHPStan clean; no deviations
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice 3: commit ffa6877 (3 files)
- 2026-12-01 masflow:checks success — slice 3: pixelforge: 1 slice checks passed
- 2026-12-01 human success — Human approved the slice 3 commit (ffa6877) incl. the two fixed error texts; checks green; guard code_audit next (Risk: high)
- 2026-12-01 guard:code_audit success — slice 3 guard code_audit: approved, 0 findings (tests/behaviour/key-safety/DECISIONS #26-28 conform)
- 2026-12-01 executor_laravel success — slice 4: 3 classes + unit test + DECISIONS #29, 4 named tests (10 cases) green, Pint and PHPStan clean; no deviations
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice 4: commit ba40d57 (5 files)
- 2026-12-01 masflow:checks success — slice 4: pixelforge: 1 slice checks passed
- 2026-12-01 human success — Human approved the slice 4 commit (ba40d57); checks green; low risk, no deviation: closed without code_audit (read with slice 6)
- 2026-12-01 executor_laravel success — slice 5: 5 files edited (3 classes, 1 test file, DECISIONS #30), 4 tests written, self-check green; no deviations
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice 5: commit 5725cd6 (5 files)
- 2026-12-01 masflow:checks success — slice 5: pixelforge: 1 slice checks passed
- 2026-12-01 human success — Human approved the slice 5 commit (5725cd6); checks green; low risk, no deviation: closed without code_audit (read with slice 6)
- 2026-12-01 executor_laravel success — slice 6: 3 files edited (client mapping, tests, DECISIONS #31-33), 13 test methods added, 123 tests green, pint and phpstan clean; no deviations
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice 6: commit 58d00ca (3 files)
- 2026-12-01 masflow:checks success — slice 6: pixelforge: 1 slice checks passed
- 2026-12-01 human success — Human approved the slice 6 commit (58d00ca); checks green; guard code_audit next (Risk: high, incl. the six Exceptions classes of slices 4-5)
- 2026-12-01 guard:code_audit success — slice 6 guard code_audit (+6 exception classes of slices 4-5): approved, no findings above info
- 2026-12-01 human success — slice fix-1: Human reviewed HU1 via explainer page: fix-1 = empty idempotency key guard, drop redundant ConnectionException catch, fix send() comment; traces-with-prompts -> HU3 card; no rename; Human says cont…
- 2026-12-01 human success — Human: light process for HU2-HU6 (short architect plan, no planner/plan reviews, bigger slices, commits without per-slice ask, guard+security before each merge, full security only HU4); close HU1 and merge with…
- 2026-12-01 executor_laravel success — slice fix-1: 3 files edited, 1 test written, 124 tests green, Pint and PHPStan 7 clean; no deviations
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice fix-1: commit 73b68a5 (3 files)
- 2026-12-01 masflow:checks success — slice fix-1: pixelforge: 1 slice checks passed
- 2026-12-01 masflow success — slice fix-1: fix-1 closed (73b68a5, checks green, Human-requested); story close gates next: security + guard story_audit + tester in parallel
- 2026-12-01 guard:story_audit warnings — story_audit HU1: approved, 0 critical, 3 info (DECISIONS wording #22/#25 quotes, #31 terse, #30 vs #33); AC1-AC16 proven; fix-1 clean
- 2026-12-01 tester rejected — story close HU1: 124/124 green, no regressions, no acceptance configured; rejected only on AC16 having no PHPUnit test (document check by approved plan §3, proven by guard story_audit) -> accepted by orchestr…
- 2026-12-01 security:story_audit warnings — HU1 story_audit approved (warnings): 15 files, no deps/CI/guardrail change, RC1-RC5 + guards hold with negative tests; composer/npm audit clean; 1 warning: secrets grep false positive at Pixelfo…
- 2026-12-01 masflow needs_human — HU1 gates green (guard, security, tester AC16 accepted); merge-story denied by the permission system; Human merges masflow/HU1 into main or allows the command
- 2026-12-01 human success — Human merged masflow/HU1 into main by hand (branch tip 73b68a5; merge-story was blocked by the permission system; no push per CLAUDE.md)
- 2026-12-01 documenter success — HU1 consolidated: history, 3 maps, R1-R4, 6 Inbox cards, HU1 to Done; CAP-PROVIDER-01 live
- 2026-12-01 masflow:archive_story needs_human — archive refused: 4 hygiene finding(s) block story HU1
- 2026-12-01 masflow needs_human — archive-story refused: cards IDEA-1 and IDEA-2 have track ? (no_track); Human assigns a track
- 2026-12-01 human success — Human: IDEA-1 and IDEA-2 get track standard; board updated; retrying archive-story
- 2026-12-01 masflow:archive_story success — story HU1 archived

## 5. Open Issues
_Unresolved findings (one line each: gate, severity, file:line, required action) and questions for the Human._
- researcher, warning (non-blocking, out of HU1 scope by Human decision), web/.github/workflows/tests.yml:22-38 — CI has no pgsql service while tests run on PostgreSQL (DECISIONS #19); documenter: add an Inbox card in Phase 6.
- architect, info (non-blocking) — global `Http::preventStrayRequests()` in web/tests/TestCase.php deferred by Human decision; documenter: add an Inbox card in Phase 6.
- guard plan_review, warning (blocks story close, not the slices), masflow.config.json projects[pixelforge] — no `test_groups`; Human adds `"test_groups": {"CAP-PROVIDER-01": ["tests/Feature/Pixelforge", "tests/Unit/Pixelforge"]}` once the test files exist, before the story-close tester runs.
- guard plan_review, info — slice-6 `code_audit` input must include the six `Exceptions/*.php` files of slices 4-5 (orchestrator). Done.
- security story_audit, warning (Human decision) — secrets grep `PIXELFORGE_API_KEY=.+` matches the test regex at web/tests/Feature/Pixelforge/PixelforgeConfigTest.php:90 (false positive): tighten the check pattern in masflow.config.json or rewrite the regex in a later slice.
- Residual risks (HU1, accepted): (a) PixelforgeError traces carry send() args (prompt, metadata, idempotency key) when zend.exception_ignore_args is off → HU3 logging decision, Inbox card; (b) Validation param/errors and providerCode unredacted/unbounded → HU3/HU5 truncate and escape; (c) base_url not scheme-checked; (d) redaction exact-match only; (e) response size unbounded, huge Retry-After not capped → HU3 job caps its wait; (f) preventStrayRequests only in PixelforgeClientTest, no fake PIXELFORGE_* in phpunit.xml → close before HU3.
