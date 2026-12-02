# HU4-HU5 — Webhook, charging, history and polling (DRAFT, not active)

_Light process: written by `architect`. Sources: PLAN.md §2, §4 HU4-HU5; ARCHITECTURE.md "Data model", "Flows" 3-5; SPEC.md "Webhooks" and "The generation object"; DECISIONS #1, #2, #4-#7, #9-#12, #15, #16. Capability: CAP-GEN-02 (+ CAP-GEN-03). Track: full. Starts after story A (HU2-HU3) is merged._

**As a** signed-in user **I want** my generations to reach their real final state, to be charged exactly once for the ones that succeed, and to watch them live in a history page **so that** I always know what happened and what it cost me, even when the provider repeats, reorders or loses its notifications.

**In scope:** webhook endpoint, signature check, `webhook_events` inbox, `ApplyProviderUpdate`, `ledger_entries`, History page with UI polling, scheduled poller for stuck generations.
**Out of scope:** deploy (HU6), admin report (HU7), balances (HU8), downloading images (#12).

## Acceptance criteria

- **AC1 Signature.** Given a POST to `/webhooks/pixelforge`, when the `Pixelforge-Signature` is missing, malformed, made with another secret or does not match the raw body, or the configured secret is empty, then the answer is 400, nothing is stored and nothing is dispatched. The check happens before the body is decoded.
- **AC2 Timestamp.** Given a valid signature whose `t` is more than 300 s away from now (past or future), then 400 and nothing stored; exactly 300 s is accepted.
- **AC3 Inbox.** Given a valid new event, then one `webhook_events` row exists (unique `event_id`), the answer is 204 and one `ApplyProviderUpdate` is dispatched. Given the same event id again, then the answer is 200, no second row and no dispatch. The route has no CSRF and no session.
- **AC4 Ping.** Given a valid `ping`, then it is stored and answered 204 and nothing is dispatched.
- **AC5 Transitions.** Given a provider snapshot, then the generation only moves to a higher rank (`GenerationStatus::canTransitionTo`); a `processing` (or any other status) that arrives after `succeeded` or `failed` changes nothing.
- **AC6 Charge once.** Given a `succeeded` snapshot, then in one transaction (row locked) the generation becomes `succeeded` with image url, usage, `completed_at`, cost and charge, and exactly two `ledger_entries` exist: `provider_cost` and `charge` = cost × 1.25 rounded up (docs example: `0.305510000` and `0.381887500`). Applying it again, by a duplicate event, a second event id or the poller, adds nothing.
- **AC7 Failed is free.** Given a `failed` snapshot, then the generation is `failed` with the provider's error code and message and has zero ledger entries.
- **AC8 Early webhook.** Given a webhook that arrives before the submit POST returned (no provider id stored yet), then the row is found by `metadata.local_id`, the update is applied, the provider id and rates are stored, and the submit job does nothing afterwards.
- **AC9 Own rates.** The cost is computed from the rates stored on the generation, never from `/v1/pricing`. A `succeeded` snapshot without usable usage or rates changes nothing (no state change without its charge).
- **AC10 History.** Given a signed-in user, then `/history` lists only their generations, newest first, each with status, estimate range, actual cost (the charge) when succeeded, the image when succeeded and a readable error when failed. A guest is redirected to login. Provider text is shown escaped.
- **AC11 Live status.** While any listed generation is `queued` or `processing`, the page reloads only the `generations` prop every 3 s; it stops when none is pending.
- **AC12 Stuck poll.** Every minute, generations `queued`/`processing` with a provider id and no change for 2 minutes are read with `GET /v1/generations/{id}` and go through the same `ApplyProviderUpdate`; poll plus a late webhook still give one charge. A provider error on one row does not stop the others.
- **AC13 Lost submit.** A stuck generation without a provider id gets `SubmitGeneration` dispatched again with the same id (the `Idempotency-Key`), unless a retry is already scheduled.
- **AC14 Safe.** The webhook secret is read only from `config('services.pixelforge.webhook_secret')`; logs carry ids and codes only (no prompt, no body, no signature, no exception object).
