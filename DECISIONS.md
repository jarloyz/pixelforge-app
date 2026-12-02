# Decisions

Some details of the assessment are deliberately left open. This file records each choice and why I made it.

| # | Decision | Choice | Why |
|---|---|---|---|
| 0 | Starter (Jetstream vs Laravel 12 Vue starter kit) | Laravel 12 Vue starter kit | The current official starter: Inertia + Vue 3 + TypeScript with login and nothing else. Jetstream adds teams, API tokens and 2FA that I would have to explain or disable |
| 1 | Money storage | bigint nanodollars + `Money` value object | Exact; provider amounts have 9 decimals; floats drift |
| 2 | Rounding the 25% markup | _pending (proposal: round up to the nanodollar)_ | |
| 3 | Estimate shown before submit | _pending (proposal: min–max range)_ | Text tokens ±15% and reasoning tokens are only known after completion |
| 4 | Matching webhooks to local records | Local UUID created before the POST, sent as `Idempotency-Key` and `metadata.local_id` | A webhook can arrive before the POST returns |
| 5 | Webhook dedupe | `webhook_events.event_id` unique, insert-or-ignore | Delivery is at least once |
| 6 | Never charge twice | `ledger_entries` unique (`generation_id`, `type`) + transition and charge in one transaction with row lock | Enforced by the database, not by application checks |
| 7 | Out-of-order events | Status rank; only move forward; finals are final | A retried `processing` can arrive after `succeeded` |
| 8 | Submit retries | Queued job; `Retry-After` + exponential backoff; capped attempts; same Idempotency-Key | Overloads and rate limits; no duplicate generations |
| 9 | Missing webhooks | Scheduler polls stuck generations through the same update path | Delivery isn't guaranteed |
| 10 | Live status | Inertia partial reload polling while pending | Simplest thing that works |
| 11 | Event sourcing | _pending (proposal: hand-rolled append-only `generation_events` + `ledger_entries`, projections in `generations`)_ | |
| 12 | Expired image URLs | Not downloaded | The spec allows it; keeps storage out of scope |
| 13 | Repository layout | Monorepo: the Laravel app lives in `web/`; the root holds `docs/`, `DECISIONS.md` and the agent workflow (`.masflow/`) | The repo shows how the work was done, not only the result. CI and deploy point at `web/` (where `composer.json` is) |
| 14 | Waiting on the concurrency limit (3 at once) | _pending (proposal: a `concurrency_limit_exceeded` 429 re-queues the job without spending an attempt, up to a time limit of about 10 minutes; only 503 and `rate_limit_exceeded` count against the attempt cap)_ | In Laravel `release()` counts as an attempt. With three `[slow]` generations (60–90 s) and `Retry-After: 5`, a cap of 5 attempts fails the fourth one after about 25 s instead of waiting |
| 15 | Stuck generation with no provider id | _pending (proposal: the scheduler re-dispatches the submit job with the same `Idempotency-Key`)_ | If the POST was lost there is no `gen_` id to poll with `GET /v1/generations/{id}`. Repeating the POST with the same key returns the existing generation or creates it, never a second one |
| 16 | `ping` webhook event | _pending (proposal: verify the signature, store it in the inbox, answer 2xx, dispatch nothing)_ | "Send test event" in the dashboard sends an event that is not a generation status change |
| 17 | Counting prompt characters | _pending (proposal: `mb_strlen` on the server; the live estimate comes from a server endpoint, not from JavaScript)_ | The docs count Unicode characters, not bytes. JavaScript's `.length` counts UTF-16 units, so an emoji counts double and the estimate would differ from the server's |
| 18 | Bounds of the ±15% text-token range | _pending (proposal: min = `ceil(n × 0.85)`, max = `floor(n × 1.15)`, with n = `ceil(chars / 4)`, in integer arithmetic)_ | The docs only show 100 → 115. When the result isn't a whole number (7 → 8.05), the real count is an integer inside the range, so the bounds round inward |
