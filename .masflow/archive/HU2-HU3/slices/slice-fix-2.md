# Slice fix-2 — security re-audit findings (HU2-HU3)

Origin: security re-audit of fix-1 (N1, N2). Does not count against story size.

Paths: `W` = `/home/jarloyz/estudio/pixelforge-app/web`; `../DECISIONS.md` = `/home/jarloyz/estudio/pixelforge-app/DECISIONS.md`.

## Files
- `W/routes/web.php`
- `W/app/Application/SubmitGeneration.php`
- `W/tests/Feature/Generation/GenerateTest.php`
- `W/tests/Feature/Generation/SubmitGenerationTest.php`
- `../DECISIONS.md`

## Changes
1. **N1 (bug, binding): separate throttle counters.** `generations.estimate` (120/min) and `generations.store` (10/min) must not share the per-user counter. Give each its own key with the throttle middleware's prefix argument (e.g. `throttle:120,1,generations-estimate` and `throttle:10,1,generations-store`) or two named limiters; plain and explicit. Behaviour of DECISIONS #51 stays: 10 submissions per minute per user, independent of estimate calls.
2. **N2 (orchestrator choice while the Human is away, PENDING Human confirmation): bound an absurd provider Retry-After.** In `SubmitGeneration`, any wait derived from a provider `Retry-After` is bounded at 3600 seconds (1 hour) before it reaches `->delay()`, on both the retry path and the concurrency path; the 1 s floor and the own-backoff 120 s cap stay. Values up to 3600 are respected exactly. Name the constant plainly (e.g. `MAX_PROVIDER_WAIT_SECONDS`).
3. **DECISIONS.md.** Update row #43 to say provider Retry-After is respected up to 1 hour (bound against absurd values; "Pending Human confirmation" on that part only). Update row #51 to say the store counter is separate from the estimate counter.

## Tests (write first, see red)
- `GenerateTest::test_estimate_calls_do_not_use_up_the_store_limit` (new): make e.g. 15 estimate calls, then 10 store calls succeed and the 11th store returns 429. Pricing is faked once per test method (one `Http::fake()` only; lessons R1).
- `SubmitGenerationTest`: add data rows/cases: a 20-digit `Retry-After` on a retryable error and on `concurrency_limit_exceeded` gives a delay of exactly 3600 and no exception; `Retry-After: 3600` gives 3600; `9999` now gives 3600 (update the existing "large retry-after is respected" case to use a value ≤ 3600, e.g. 3000 → 3000, and add the 9999 → 3600 case).
- All existing tests stay green.

## Done when
`tests/Feature/Generation tests/Unit/Domain tests/Feature/Pixelforge` green through Sail; Pint and PHPStan level 7 clean; only the listed files changed.
