# Slice fix-1 — story-close findings (HU4-HU5)

Origin: security story_audit W1, W2, I2, I4 and guard info 1. Does not count against story size. No Human decision needed (DECISIONS #52 webhook throttle stays pending for the Human).

Paths: `W` = `/home/jarloyz/estudio/pixelforge-app/web`; `../DECISIONS.md` = `/home/jarloyz/estudio/pixelforge-app/DECISIONS.md`.

## Files
- `W/app/Application/RequestGeneration.php`
- `W/app/Application/SubmitGeneration.php`
- `W/app/Application/ApplyProviderUpdate.php`
- `W/app/Http/Controllers/PixelforgeWebhookController.php`
- `W/tests/Feature/Generation/SubmitGenerationTest.php`
- `W/tests/Feature/Generation/PollStuckGenerationsTest.php`
- `W/tests/Feature/Billing/ApplyProviderUpdateTest.php`
- `W/tests/Feature/Webhook/PixelforgeWebhookTest.php`
- `../DECISIONS.md` (only if a row's wording must change)

## Changes
1. **W1 — no second submit chain under queue backlog.** A `SubmitGeneration` job for a row whose `next_submit_at` is in the future returns without sending anything (except the job that set it: pass the expected due time or attempt so the scheduled job itself still runs; keep it plain, e.g. the job compares its own planned run time with the row's `next_submit_at`, or the row stores which attempt is due). Also set `next_submit_at` (= now) when `RequestGeneration` dispatches the first job, so the poller's guard holds before the first job runs. Effect: while any submit job for a row is pending or scheduled, the poller and duplicate jobs send nothing.
2. **W2 — negative test for the https-only image_url filter.** No production change unless the test exposes a bug.
3. **I2 — log the provider id mismatch** in `ApplyProviderUpdate` (ids only, no snapshot), so DECISIONS #55 "ignored and logged" is true.
4. **I4 — out-of-range delivery attempt.** In the webhook controller, a `Pixelforge-Delivery-Attempt` that is not digits or does not fit the column (e.g. > 2147483647, or simply > 1000) is stored as null instead of causing a 500.

## Tests (write first, see red — lessons R5; one Http::fake() per method — R1)
- `SubmitGenerationTest::test_a_second_job_for_the_same_row_sends_nothing_while_a_retry_is_scheduled` (new).
- `PollStuckGenerationsTest::test_first_job_not_yet_run_is_not_submitted_again` (new): a row created by RequestGeneration with the worker not running (Queue::fake) is not re-dispatched by the poller within the guard window.
- `ApplyProviderUpdateTest::test_unsafe_image_url_is_not_stored` (new, data provider: `javascript:alert(1)`, `data:image/png;base64,AA`, `http://example.com/a.png`): image_url null, charge still written.
- `ApplyProviderUpdateTest::test_provider_id_mismatch_is_logged_with_ids_only` (new).
- `PixelforgeWebhookTest::test_invalid_json_with_bad_signature_is_rejected_as_invalid_signature` (new; guard info 1: proves the signature is checked before decoding).
- `PixelforgeWebhookTest::test_oversized_delivery_attempt_is_stored_as_null` (new).
- All existing tests stay green.

## Done when
`tests/Feature tests/Unit` green through Sail; Pint and PHPStan level 7 clean; only the listed files changed.
