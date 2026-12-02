# Slice 6 — Map provider errors by code   (HU1 · pixelforge · infrastructure · risk: high)

`R` = `/home/jarloyz/estudio/pixelforge-app`, `W` = `R/web`, `PX` = `W/app/Infrastructure/Pixelforge`. TDD: tests first.

- **Create/modify:**
  - `W/tests/Feature/Pixelforge/PixelforgeClientTest.php` — add the tests below; slice 2-3 tests stay unchanged and green.
  - `PX/PixelforgeClient.php` — only the private method that turns a non-2xx `Response` into an exception, plus one new private method for the `Retry-After` rule.
  - `R/DECISIONS.md` — rows #31-#33.

- **Guard `code_audit` input (guard F2):** the client, its test and the six classes of slices 4-5, `PX/Exceptions/{RateLimited,ConcurrencyLimited,Overloaded,DailyLimit,ContentPolicy,Validation}.php`. List these paths in the result.

- **Mapping contract** — one `match` on the provider code string, never on the status (core_architecture §4.7):
  - `rate_limit_exceeded` → `RateLimited`; `concurrency_limit_exceeded` → `ConcurrencyLimited`; `overloaded` → `Overloaded`; each with `retryAfter`.
  - `daily_limit_exceeded` → `DailyLimit`; `content_policy_violation` → `ContentPolicy`.
  - `validation_failed` → `Validation`, with `param` and `errors`.
  - Anything else, or no code → plain `PixelforgeError`.
  - Message, `status` and `providerCode` are built as in slices 2-3 (key redacted, any JSON shape tolerated) and passed to the chosen class.
  - `retryAfter` (D-b): `$response->header('Retry-After')`; `ctype_digit` true → `(int)`, otherwise null. No `trim()`, default, date parsing or `float`.
  - `Validation` (D-a): `param` = `error.param` if a string, else null; `errors` = `error.errors` if an array, else `[]`.

- **Tests to add** (same `setUp()`; bodies shaped as docs/SPEC.md:55-64):
  - `test_rate_limit_exceeded_throws_rate_limited_with_retry_after` (AC6): 429 + `Retry-After: 7` → `RateLimited`, 7.
  - `test_concurrency_limit_exceeded_throws_concurrency_limited` (AC7): 429 + `Retry-After: 5` → `ConcurrencyLimited`, 5, not an instance of `RateLimited`.
  - `test_daily_limit_exceeded_throws_daily_limit` (AC8): 429 → `DailyLimit`.
  - `test_overloaded_throws_overloaded_with_retry_after` (AC9): 503 + `Retry-After: 2` → `Overloaded`, 2.
  - `test_retry_after_is_an_integer_only_when_digits_only` (AC6, D-b; provider, each of the three retry codes): `'7'`→7, `'0'`→0 (`assertSame`), `'007'`→7; header missing, `''`, `'-1'`, `'+5'`, `'1.5'`, `'7s'`, `'Wed, 21 Oct 2026 07:28:00 GMT'` → null.
  - `test_huge_retry_after_is_a_positive_integer`: `'99999999999999999999'` → `is_int` and > 0 (no float, no negative).
  - `test_validation_failed_exposes_param_and_errors` (AC10): 422 with the docs' example body → `Validation`, `param` `'size'`, `errors` identical.
  - `test_validation_failed_without_param_or_errors_uses_defaults` (D-a; provider): both absent; `param` 12; `errors` a string; `errors` null → still `Validation`, with null / `[]`.
  - `test_content_policy_violation_throws_content_policy` (AC10): 400 → `ContentPolicy`.
  - `test_typed_errors_expose_status_code_and_message` (AC11; provider, six codes): `instanceof PixelforgeError`; `status`, `providerCode`, `getMessage()` from the body.
  - `test_errors_are_chosen_by_code_not_by_status`: 429 `some_new_limit`, 503 `maintenance`, 503 HTML → exactly `PixelforgeError`.
  - `test_typed_failures_send_exactly_one_request` (AC14; provider, six mapped codes): one request each.
  - `test_typed_error_message_never_contains_the_api_key` (AC15, RC1): 429 `rate_limit_exceeded` whose message holds the fake key → key absent from `getMessage()` and from `print_r($e->getTrace(), true)`; `getPrevious()` null.
  - At least one typed test goes through `getGeneration` and one through `createGeneration`.

- **Read before editing:** the client and its test; `PX/Exceptions/*.php` (three constructor shapes); `W/vendor/laravel/framework/src/Illuminate/Http/Client/Response.php` (180: `header()`); `R/docs/SPEC.md` (55-65).

- **Fallbacks:** headers via `Http::response($body, 429, ['Retry-After' => '7'])`. No padded row (`' 7 '`): PSR-7 strips it. If the HTTP layer refuses an empty header value, drop only the `''` row and report it. Run (in `W`): `./vendor/bin/sail test tests/Feature/Pixelforge/PixelforgeClientTest.php`.

- **Invariants:** `'0'` is 0, never null (no truthiness check, no `empty()`, no cast before `ctype_digit`). No sleep, retry or log (DECISIONS #8, #14). No new class, helper or trait.

- **DECISIONS rows** (Decision → Choice → Why):
  - #31 Typed provider errors → the mapping above, chosen by `error.code`, never by the status → three different errors share 429.
  - #32 `Retry-After` → the D-b rule (`'0'` is 0, `'007'` is 7; otherwise null; no default, no cap) → the job decides its fallback and its maximum wait.
  - #33 `Validation` with missing fields → the D-a rule → the code classifies the error; a malformed detail must not hide it.

- **Done when:** new tests fail first and pass after; all earlier tests still pass; the key is read only in the request builder and the redaction step, never a method parameter, property or exception-constructor argument (RC1); rows #31-#33 exist; only the three files above changed.
