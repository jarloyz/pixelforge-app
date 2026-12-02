# Decisions

Some details of the assessment are deliberately left open. This file records each choice and why I made it.

| # | Decision | Choice | Why |
|---|---|---|---|
| 0 | Starter (Jetstream vs Laravel Vue starter kit) | Laravel 13 Vue starter kit (current `main`), keeping only registration and login | The current official starter: Inertia 3 + Vue 3 + TypeScript. Its installer lets you drop features, so email verification, 2FA, passkeys and password confirmation were removed: less code to explain. Jetstream adds teams and API tokens I would have to explain or disable. The kit brings Fortify (auth backend) and Wayfinder (typed routes for the frontend) |
| 1 | Money storage | bigint nanodollars + `Money` value object | Exact; provider amounts have 9 decimals; floats drift |
| 2 | Rounding the 25% markup | Round up to the nanodollar | Never charge less than cost + 25%. The most the user overpays is one nanodollar |
| 3 | Estimate shown before submit | A range: "between $X and $Y" (min and max cost, both × 1.25) | Text tokens ±15% and reasoning tokens are only known after completion |
| 4 | Matching webhooks to local records | Local UUID created before the POST, sent as `Idempotency-Key` and `metadata.local_id` | A webhook can arrive before the POST returns |
| 5 | Webhook dedupe | `webhook_events.event_id` unique, insert-or-ignore | Delivery is at least once |
| 6 | Never charge twice | `ledger_entries` unique (`generation_id`, `type`) + transition and charge in one transaction with row lock | Enforced by the database, not by application checks |
| 7 | Out-of-order events | Status rank; only move forward; finals are final | A retried `processing` can arrive after `succeeded` |
| 8 | Submit retries | Queued job; `Retry-After` + exponential backoff; capped attempts; same Idempotency-Key | Overloads and rate limits; no duplicate generations |
| 9 | Missing webhooks | Scheduler polls stuck generations through the same update path | Delivery isn't guaranteed |
| 10 | Live status | Inertia partial reload polling while pending | Simplest thing that works |
| 11 | Event sourcing | None. `generations` is a plain table with a status column and one transition rule; `webhook_events` and `ledger_entries` stay append-only | The minimum that is correct: less code to explain and extend live. The inbox and the ledger already record every event received and every money movement. Trade-off: no stored history of status changes that didn't come from a webhook |
| 12 | Expired image URLs | Not downloaded | The spec allows it; keeps storage out of scope |
| 13 | Repository layout | Monorepo: the Laravel app lives in `web/`; the root holds `docs/`, `DECISIONS.md` and the agent workflow (`.masflow/`) | The repo shows how the work was done, not only the result. CI and deploy point at `web/` (where `composer.json` is) |
| 14 | Waiting on the concurrency limit (3 at once) | A `concurrency_limit_exceeded` 429 re-queues the job without spending an attempt, up to a time limit of about 10 minutes; only 503 and `rate_limit_exceeded` count against the attempt cap | In Laravel `release()` counts as an attempt. With three `[slow]` generations (60–90 s) and `Retry-After: 5`, a cap of 5 attempts fails the fourth one after about 25 s instead of waiting |
| 15 | Stuck generation with no provider id | The scheduler re-dispatches the submit job with the same `Idempotency-Key` | If the POST was lost there is no `gen_` id to poll with `GET /v1/generations/{id}`. Repeating the POST with the same key returns the existing generation or creates it, never a second one |
| 16 | `ping` webhook event | Verify the signature, store it in the inbox, answer 2xx, dispatch nothing | "Send test event" in the dashboard sends an event that is not a generation status change |
| 17 | Counting prompt characters | `mb_strlen` on the server; the live estimate comes from a server endpoint, not from JavaScript | The docs count Unicode characters, not bytes. JavaScript's `.length` counts UTF-16 units, so an emoji counts double and the estimate would differ from the server's |
| 18 | Bounds of the ±15% text-token range | min = `ceil(n × 0.85)`, max = `floor(n × 1.15)`, with n = `ceil(chars / 4)`, in integer arithmetic | The docs only show 100 → 115. When the result isn't a whole number (7 → 8.05), the real count is an integer inside the range, so the bounds round inward |
| 19 | Database | PostgreSQL 18 (Sail `pgsql` service), also for the test suite | The no-double-charge rule depends on a unique constraint, insert-or-ignore and a row lock inside one transaction; running the tests on the same engine as production means those behave the same in both |
| 20 | Pixelforge configuration | `services.pixelforge` with `key` (`PIXELFORGE_API_KEY`), `webhook_secret` (`PIXELFORGE_WEBHOOK_SECRET`) and `base_url` (`PIXELFORGE_BASE_URL`, default = the public URL of the docs); `.env.example` lists key and secret empty and the base URL filled in | Secrets only in `.env`; one key per environment; an empty `PIXELFORGE_BASE_URL=` copied by `composer setup` would override the config default with an empty string |
