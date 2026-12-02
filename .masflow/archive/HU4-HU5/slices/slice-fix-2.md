# Slice fix-2 — re-audit follow-ups (HU4-HU5)

Origin: guard re-audit warning (DECISIONS #62 stale) and security re-audit info (markFailed ignores provider_id). Small.

Paths: `W` = `/home/jarloyz/estudio/pixelforge-app/web`; `../DECISIONS.md` = `/home/jarloyz/estudio/pixelforge-app/DECISIONS.md`.

## Files
- `W/app/Application/SubmitGeneration.php`
- `W/tests/Feature/Generation/SubmitGenerationTest.php`
- `../DECISIONS.md`

## Changes
1. **markFailed must not fail an accepted submit.** Inside the locked transaction of `SubmitGeneration::markFailed`, also return without changing anything when the row already has a `provider_id` (another chain's submit was accepted; the provider's own update will decide the final state through ApplyProviderUpdate). Logs ids only.
2. **DECISIONS.md wording.** Reword row #62 so it describes the current behaviour: `RequestGeneration` stamps `next_submit_at` when it dispatches the first job; each re-dispatched job carries its planned due time (`dueAt`) and a job whose `dueAt` differs from a future `next_submit_at` sends nothing; the poller re-submits only when `next_submit_at` is null or older than 120 s. Add one clause to #44: the self re-dispatch carries its planned due time. Keep any existing "Pending Human confirmation" marker on #62.

## Tests (red first — R5; one Http::fake per method — R1)
- `SubmitGenerationTest::test_does_not_fail_a_row_whose_submit_was_accepted_by_another_job` (new): a row with `provider_id` set and a job that exhausts its attempts (or hits a non-retryable error) leaves status unchanged and writes no error.
- All existing tests stay green.

## Done when
`tests/Feature tests/Unit` green through Sail; Pint and PHPStan level 7 clean; only the listed files changed.
