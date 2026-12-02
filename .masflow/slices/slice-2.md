# Slice 2 — Client core: create, get, base error   (HU1 · pixelforge · infrastructure · risk: high)

`R` = `/home/jarloyz/estudio/pixelforge-app`, `W` = `R/web`, `PX` = `W/app/Infrastructure/Pixelforge`.

- **Create/modify:**
  - `PX/Exceptions/PixelforgeError.php` (new) — `class PixelforgeError extends \RuntimeException` (not final); `__construct(string $message, public readonly ?int $status = null, public readonly ?string $providerCode = null)`; no `$previous`.
  - `PX/PixelforgeClient.php` (new) — `final class PixelforgeClient`, no constructor, no properties; docblocks `array<string, mixed>`, `@throws PixelforgeError`:
    - `createGeneration(array $parameters, string $idempotencyKey): array` — one `POST {base_url}/generations`, header `Idempotency-Key`, `$parameters` unchanged as JSON body.
    - `getGeneration(string $id): array` — one `GET {base_url}/generations/{id}`, id percent-encoded.
    - Private: a request builder, a sender, a mapper of a non-2xx `Response` to the exception.
  - `W/tests/Feature/Pixelforge/PixelforgeClientTest.php` (new) — `extends Tests\TestCase`, no `#[Group]`.
  - `R/DECISIONS.md` — rows #21-#25.

- **Client contract:**
  - Base URL read at call time. Bearer key, `Accept: application/json`, connect timeout 5 s, response timeout 15 s; never `retry()` or `throw()`.
  - Key (RC1): read from config only in the request builder and the redaction step; never a method parameter, property or exception-constructor argument.
  - 2xx (D-e): if the raw body, trimmed, does not start with `{` or does not decode to an array → `PixelforgeError('Pixelforge returned an unexpected response body (HTTP <status>)', <status>, null)`; else the decoded array as-is (`{}` → `[]`).
  - Not 2xx: `status`; `providerCode` = `error.code` if a string, else null; message = `error.message` if a string, else `'Pixelforge request failed (HTTP <status>)'`. Plain class only.
  - `ConnectionException` → `PixelforgeError('Pixelforge connection failed')`, status and code null; framework text not reused, nothing chained (D-h).
  - Redaction: `str_replace` the configured key with `[redacted]` in a provider message. No log, `report()` or dump.

- **Tests** — `setUp()`: `Http::preventStrayRequests()` (D-c); key `test-pixelforge-key`, base URL `https://pixelforge.test/v1`:
  - `test_create_generation_posts_parameters_with_bearer_and_idempotency_key` (AC3): one POST, exact URL, `Authorization: Bearer test-pixelforge-key`, `Accept: application/json`, `Idempotency-Key`, `data()` identical (with `reference_images`, `metadata`).
  - `test_create_generation_returns_the_decoded_body_unchanged` (AC3): 202, object of docs/SPEC.md:75-97 → `assertSame`.
  - `test_get_generation_sends_one_get_with_bearer` (AC4): exact URL, bearer; body as-is.
  - `test_get_generation_encodes_the_id_in_the_path`: `gen_1/../x` is one encoded segment.
  - `test_rates_stay_decimal_strings` (AC5): `assertSame('12.50', ...)` per rate.
  - `test_unmapped_code_throws_a_plain_pixelforge_error` (AC12; provider): 401 `invalid_api_key`, 404 `not_found`, 409 `idempotency_key_reused`, 418 `some_new_code`, 500 `internal_error` → exactly `PixelforgeError`; status, code, message from the body.
  - `test_success_with_non_object_body_throws_a_plain_pixelforge_error` (AC12, D-e; provider, raw bodies): `''`, `<html>ok</html>`, `"ok"`, `42`, `null`, `[]`, `[1,2]`, `{broken` → status 200, code null.
  - `test_success_with_empty_object_returns_an_empty_array` (D-e): `{}` → `[]`.
  - `test_connection_failure_throws_a_pixelforge_error` (AC13): status and code null.
  - `test_failures_send_exactly_one_request` (AC14): HTTP error, non-object 2xx, connection failure.
  - `test_exception_message_never_contains_the_api_key` (AC15): 401 whose message holds the key; connection failure.
  - `test_exception_trace_never_contains_the_api_key` (AC15, RC1): HTTP error and connection failure → key absent from `print_r($e->getTrace(), true)`, `getPrevious()` null. Not `(string) $e` (it cuts arguments).
  - `test_requests_use_fixed_timeouts`: options `connect_timeout` 5, `timeout` 15.

- **Read before editing:** the Laravel HTTP client lines of handoff §2; `R/docs/SPEC.md` (54-97).

- **Fallbacks:** failed connection = `Http::failedConnection()`; if `assertSentCount` misses it, count calls in a fake closure. Guzzle options = second closure argument (unverified). A named test that cannot work is reported, never dropped. Run (in `W`): `./vendor/bin/sail test tests/Feature/Pixelforge/PixelforgeClientTest.php`.

- **DECISIONS rows** (quoted Why = the Human's words, verbatim):
  - #21 concrete client: create + retrieve, decoded arrays, no interface until HU3 (Why: handoff §1).
  - #22 fixed 5 s / 15 s timeouts, no client retry. Why: "Creating a generation only queues it (202) and retrieving is a read, so both answer fast; a short limit keeps a slow provider from holding a queue worker. Retries belong to the job (#8), not the client."
  - #25 stray-request guard only in this test class. Why: "HU1 only adds the client, so the guard lives where the only code that calls Pixelforge is; enabling it in the base TestCase would change every starter-kit test and is decided separately, before HU3."
  - #23 `PixelforgeError` base: `?int status`, `?string providerCode` (`Exception::$code` is an int), no class for 401/404/409. Must say "no previous exception chained" (why: its trace can carry the bearer key; cost accepted: the exact cURL cause is lost) and "the configured key is replaced by `[redacted]` in provider messages" (why: a provider may echo it).
  - #24 (Human-approved) a 2xx body must be a JSON object, by the rule above; `[]` and `[1,2]` throw, `{}` returns `[]`. Why: a generation is an object read by key.

- **Done when:** tests written first: fail, then pass; no `float`, `retry(` or log call in the client; rows #21-#25 exist; only the four files above changed.
