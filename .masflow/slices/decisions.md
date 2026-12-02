# HU4-HU5 — DECISIONS rows #52-#64 (appended to `/home/jarloyz/estudio/pixelforge-app/DECISIONS.md` by slice 1, text as given)

Format of the file: `| # | Decision | Choice | Why |`. Keep every "Pending Human confirmation" mark.

| 52 | Webhook route | `POST /webhooks/pixelforge` in `routes/webhooks.php`, loaded outside the `web` group: no session, no CSRF, no throttle | Pixelforge has no CSRF token; an unsigned request costs one HMAC and writes nothing |
| 53 | Signature check | `t` digits only, `v1` compared with `hash_equals`, window ±300 s inclusive, on the raw body before decoding; an empty configured secret rejects everything; every failure is the same 400 | Fail closed; the answer does not say which check failed |
| 54 | Webhook identity and answers | Event id and type are read from the signed body, never from headers (`Pixelforge-Delivery-Attempt` is stored as information). New: 204. Duplicate: 200. Signed but not an event: 400. Unknown type: stored, 204, nothing dispatched | Headers are not signed |
| 55 | Finding the generation | By `metadata.local_id` (must be a UUID), else by `provider_id`; a snapshot whose `id` differs from the stored provider id is ignored and logged | #4; a wrong match would charge the wrong user |
| 56 | Rates when the webhook wins the race | Stored rates are used; when none are stored yet, the snapshot's `rates` are stored first and then used | Extends #50: both are the provider's rates for that generation |
| 57 | `succeeded` without usable usage or rates | Nothing changes and the job fails; the poller tries again | A generation is never `succeeded` without its charge |
| 58 | Ledger rows | `occurred_at` is the provider's `completed_at` (UTC). Rows outlive their user and generation (`user_id`, `generation_id` set null). Pending Human confirmation | Provider costs must still add up to `/v1/usage` after an account is deleted (closes the note on #48) |
| 59 | Failed here, succeeded at the provider | The row stays `failed`, nothing is charged, a warning is logged. Pending Human confirmation (alternative: record only `provider_cost`) | Finals never change (#7); it needs 5 lost answers in a row |
| 60 | UI timings | History reloads every 3 s while anything is pending; "stuck" is no change for 2 minutes | Decided by the Human (closes #38) |
| 61 | Stuck poller | Up to 50 rows per run, oldest first; a provider error is logged and skipped; the poller never fails a row and never gives up. Pending Human confirmation | Stays under 60 requests per minute |
| 62 | `next_submit_at` | The submit job stores when its next attempt is due; the scheduler submits again only when there is no provider id and no attempt due in the future. Pending Human confirmation | A waiting job is not a lost job: a second chain would break `Retry-After` and spend the rate limit |
| 63 | History display | Last 50, newest first, no pagination; "Actual cost" is the charge (provider cost is not shown to users); money stays the exact 9-decimal string. Pending Human confirmation | Nothing to round or defend (closes #46) |
| 64 | After submit | The user is sent to History. Pending Human confirmation | That is where the status is |
