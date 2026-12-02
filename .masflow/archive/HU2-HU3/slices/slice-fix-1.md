# Slice fix-1 — story-close fixes (HU2-HU3)

Origin: guard and security story_audit warnings, decided by the Human on 2026-12-01. Does not count against story size.

Paths: `W` = `/home/jarloyz/estudio/pixelforge-app/web`; `../DECISIONS.md` = `/home/jarloyz/estudio/pixelforge-app/DECISIONS.md`.

## Files
- `W/app/Application/SubmitGeneration.php`
- `W/tests/Feature/Generation/SubmitGenerationTest.php`
- `W/routes/web.php`
- `W/tests/Feature/Generation/GenerateTest.php`
- `../DECISIONS.md`

## Changes (Human decisions, binding)
1. **Always respect Retry-After.** The wait after a retryable error is `max(Retry-After, own backoff)`. The 120 s cap applies ONLY to the job's own exponential backoff, never to a provider `Retry-After`. A `Retry-After: 9999` waits 9999 s.
2. **Concurrency wait floor.** A `concurrency_limit_exceeded` re-dispatch waits at least 1 second (also when `Retry-After` is `0` or missing), still without spending an attempt and still bounded by the ~10-minute limit from `created_at`. Same floor for any other `Retry-After: 0`.
3. **Throttle submissions.** `generations.store` gets a per-user limit of 10 requests per minute (Laravel `throttle` middleware or a named limiter keyed by user id; plain and explicit). The 11th request in a minute returns 429 and creates no row and dispatches no job.
4. **DECISIONS.md.** Remove the "Pending Human confirmation" marker from rows #35 and #44-#50 (the Human confirmed them). Rewrite row #43 to the new rule (max(Retry-After, backoff); cap only on own backoff; 1 s floor). Append one new row after #50 for the submit throttle (10/min per user; why: open registration plus one shared provider key and a 500/day limit).

## Tests (write first, see red)
- `SubmitGenerationTest::test_retry_waits_for_retry_after_or_backoff`: update the "capped at 120" case so a large Retry-After (e.g. 9999) waits 9999; keep a case showing the own backoff is capped at 120.
- `SubmitGenerationTest::test_concurrency_retry_after_zero_waits_at_least_one_second` (new): Retry-After 0 on concurrency_limit_exceeded → re-dispatch delay ≥ 1 and attempt unchanged.
- `GenerateTest::test_store_is_limited_to_10_per_minute_per_user` (new): 10 succeed, the 11th returns 429, row count stays 10.
- One `Http::fake()` per test method (lessons R1). All existing tests stay green.

## Done when
`tests/Feature/Generation tests/Unit/Domain tests/Feature/Pixelforge` green through Sail; Pint and PHPStan level 7 clean; only the listed files changed.
