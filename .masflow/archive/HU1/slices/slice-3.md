# Slice 3 — Client hardening: malformed errors, transport, redirects, id, unset key   (HU1 · pixelforge · infrastructure · risk: high)

`R` = `/home/jarloyz/estudio/pixelforge-app`, `W` = `R/web`, `PX` = `W/app/Infrastructure/Pixelforge`, `HC` = `W/vendor/laravel/framework/src/Illuminate/Http/Client`. TDD: tests first.

- **Create/modify:**
  - `W/tests/Feature/Pixelforge/PixelforgeClientTest.php` — add the tests below; slice 2 tests stay unchanged and green.
  - `PX/PixelforgeClient.php` — only the private methods of slice 2 and one guard at the top of `getGeneration`. Public signatures unchanged; no new class, helper or trait.
  - `R/DECISIONS.md` — rows #26-#28.

- **Contract added:**
  - Error body (security RC2): a non-2xx body of any JSON shape raises no PHP warning or `TypeError`. `providerCode` = `error.code` only when the body decodes to an array, `error` is an array and `code` is a string; same rule for the message. Otherwise null and the slice 2 fixed text.
  - Transport (AC13): around the send call catch exactly `Illuminate\Http\Client\ConnectionException`, `Illuminate\Http\Client\HttpClientException` and `GuzzleHttp\Exception\TransferException` → `PixelforgeError('Pixelforge connection failed')`, nothing chained. Never `\Throwable` or `\Exception`: they would swallow `StrayRequestException`.
  - Redirects (D-i): the builder calls `withoutRedirecting()` (`HC/PendingRequest.php:605`, verify); a 3xx is a non-2xx → `PixelforgeError` with that status. `withoutVerifying()` and any `verify` option are never used.
  - Id (D-j): `getGeneration` with `''`, `'.'` or `'..'` throws `PixelforgeError('Pixelforge generation id is not valid')` (status and code null) before any request is built. Every other id is still sent, encoded.
  - Unset key (D-k): configured key null or `''` → the builder throws `PixelforgeError('Pixelforge API key is not configured')` (status and code null; wording for the Human's diff review) before anything is sent. The id guard runs first.
  - Redaction (security RC3): redact only when the configured key is a non-empty string (`str_replace` never gets a null or empty search).
  - Base URL: trailing `/` removed before the path is appended.

- **Tests to add** (slice 2 `setUp()`; raw string bodies):
  - `test_non_json_error_body_gives_null_code_and_fixed_message` (AC12, D-d): 500 HTML, 502 empty body.
  - `test_error_body_of_any_json_shape_gives_a_plain_pixelforge_error` (AC12, RC2; provider, status 500): `{"error":"boom"}`, `{"error":null}`, `{"error":[1,2]}`, `[1,2]`, `"boom"`, `{"error":{"code":123,"message":["x"]}}` → exactly `PixelforgeError`, status 500, `providerCode` null, message `'Pixelforge request failed (HTTP 500)'`.
  - `test_timeout_throws_a_pixelforge_error_with_the_fixed_message` (AC13): a `ConnectionException` with text `cURL error 28` → exactly the fixed message.
  - `test_other_transport_exceptions_throw_a_pixelforge_error` (AC13; provider): the closure throws a `TransferException`, an `HttpClientException` → exactly `PixelforgeError`, fixed message, `getPrevious()` null.
  - `test_stray_request_exception_is_not_converted`: only another host faked → `StrayRequestException`, not a `PixelforgeError`.
  - `test_redirects_are_not_followed` (D-i, AC14): faked 302 with a `Location` header → `PixelforgeError`, status 302, exactly one request; in the fake closure `allow_redirects` is false and `verify` is not false.
  - `test_get_generation_rejects_unusable_ids` (D-j; provider `''`, `'.'`, `'..'`): `PixelforgeError`; `Http::assertNothingSent()`.
  - `test_missing_api_key_still_throws_a_pixelforge_error` (AC15, D-k; provider key null, `''`; under `Http::fake()`): exactly `PixelforgeError` with the fixed text, status and code null; `Http::assertNothingSent()`; no `ErrorException` or `TypeError`.
  - `test_base_url_trailing_slash_is_ignored`: base URL `https://pixelforge.test/v1/` → the same exact URL, no `//`.
  - `test_client_writes_no_log_line` (AC15): `Log::spy()` around a success and a failure → `log` and the eight level methods never called.

- **Read before editing:** the client and its test (slice 2); `HC/PendingRequest.php` (538, 605, 1283, 2136, 2168: what `send` converts); `HC/StrayRequestException.php` (must extend neither caught class; if it does, stop and report).

- **Fallbacks:**
  - Guzzle options = second argument of the fake closure (unverified); if unreadable, report a deviation.
  - No named test or provider row may be dropped: one that cannot work is a deviation to report.
  - Run (in `W`): `./vendor/bin/sail test tests/Feature/Pixelforge/PixelforgeClientTest.php`.

- **DECISIONS rows** (Decision → Choice → Why):
  - #26 Redirects and TLS → the client never follows a redirect (a 3xx becomes `PixelforgeError` with its status) and never disables certificate verification → a redirect would resend the bearer key and the parameters to a host chosen by the response.
  - #27 Generation id → `getGeneration` rejects `''`, `'.'` and `'..'` with `PixelforgeError` before sending anything → those ids change the request path (list endpoint, parent path) instead of naming a generation.
  - #28 (Human) Unset API key → key null or `''`: `PixelforgeError` with a fixed text before sending anything → the user's parameters never leave the server unauthenticated, and it is consistent with rejecting unusable ids before sending.

- **Done when:** new tests fail first and pass after (the non-JSON, timeout, stray-request and no-log tests may pass at once: they pin slice 2 behaviour); slice 2 tests still pass; no `\Throwable`, `withoutVerifying` or `'verify'` in the client; the key is still read only in the builder and the redaction step; rows #26-#28 exist; only the three files above changed.
