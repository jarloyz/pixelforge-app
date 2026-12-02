# Slice fix-1 — Human review fixes (HU1)

Origin: the Human's review of the full HU1 diff (2026-12-01). Not a gate rejection. Does not count against the story size.

Paths: `W` = `/home/jarloyz/estudio/pixelforge-app/web`; `../DECISIONS.md` = `/home/jarloyz/estudio/pixelforge-app/DECISIONS.md`.

## Files
- `W/app/Infrastructure/Pixelforge/PixelforgeClient.php`
- `W/tests/Feature/Pixelforge/PixelforgeClientTest.php`
- `../DECISIONS.md`

## Changes (Human decisions, binding)
1. **Empty idempotency key.** `createGeneration($parameters, $idempotencyKey)` rejects an idempotency key that is `''` (after no trimming: exactly the empty string) by throwing a plain `PixelforgeError` with the fixed client text `'Pixelforge idempotency key is not valid'`, status null and `providerCode` null, BEFORE anything is built or sent. Same placement and style as the `getGeneration` id guard (D-j). The guard runs before the unset-key check, like the id guard.
2. **Redundant catch.** The multi-catch around the send lists `ConnectionException|HttpClientException|TransferException`; `ConnectionException` already extends `HttpClientException`. Remove `ConnectionException` from the catch (and its `use` line if unused). Behaviour must not change: the existing connection-failure, timeout and other-transport tests stay green and unchanged. Still never `\Throwable`.
3. **`send()` comment.** The comment saying the response is never an argument of a call that can throw is inaccurate: `retryAfter($response)` receives it. Rewrite it to say what is true: the key and the Request/Response never reach an exception constructor or anything chained; `retryAfter()` receives the Response but only reads a header and never throws.

## Tests (write first, see red)
- `test_create_generation_rejects_an_empty_idempotency_key`: `''` gives exactly `PixelforgeError` (assert `$e::class`), the fixed text, status null, providerCode null, and `Http::assertNothingSent()`. One `Http::fake()` at most per test method (slice-2 rule).
- Existing tests: all green, none renamed or removed.

## DECISIONS.md
Append row **#34** after #33, table style: Decision `Empty idempotency key`; Choice `createGeneration rejects '' with PixelforgeError before sending`; Why `A key that cannot identify the request would let a retry create a second generation; rejecting it before sending matches the id guard (#27).` (State the reason itself; do not cite the handoff or any .masflow file. If #27 is not the id-guard row, cite the right row number.)

## Done when
Test file green through Sail; Pint and PHPStan level 7 clean on `app/Infrastructure`; only the three files changed; key-safety invariants unchanged (key read only in `newRequest()` and `redact()`, nothing chained, no log).
