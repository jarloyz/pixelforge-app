# Architecture

Take-home assessment for PromptEdit: a Laravel + Vue + Inertia app where users generate images through **Pixelforge**, a simulated provider, and are charged provider cost + 25%, exactly once.

- **Spec:** [SPEC.md](SPEC.md)
- **Plan and stories:** [PLAN.md](PLAN.md)
- **Choices and their reasons:** [../DECISIONS.md](../DECISIONS.md)

> **What gets graded:** correct money, robustness against provider misbehaviour, clear UX and readable code. Small and exact beats big and approximate. The interview includes walking through this code and **extending it live**, so every piece must stay simple enough to explain.

## Principles

1. **TDD.** Write the failing test first, then the code. Money and state transitions are covered by unit tests. Each Pixelforge behaviour (`[fail]`, `[duplicate]`, out-of-order events, 429/503) has a feature test with `Http::fake()`.
2. **SOLID, pragmatic.**
   - Small classes with a single reason to change.
   - Depend on interfaces at the provider boundary (`ImageProvider`), so tests fake it and another provider could plug in.
   - No interfaces where there is only one implementation and no test seam.
3. **No event sourcing, the minimum that is correct** (DECISIONS.md #11). `generations` is a plain table with a status column and one transition rule. Only two tables are append-only, because they are the audit trail: the webhook inbox and the money ledger.
4. **Money is integers.** Use `bigint` **nanodollars** wrapped in a `Money` value object. Never use floats. Provider rates are decimal strings and get parsed exactly.
5. **Idempotency everywhere.**
   - Event ids are unique.
   - Provider calls carry an `Idempotency-Key`.
   - A charge is unique per generation.
   - Final states never move back.

## Layers

```
app/
  Domain/            pure PHP, no Laravel facades: unit-tested in isolation
    Money/           Money (nanodollars), Markup
    Pricing/         PricingService: estimate(min,max) from /v1/pricing data; actual(usage, rates)
    Generation/      GenerationStatus (enum with ordering), the state-transition rule
  Application/       use cases (one class each, single public method)
    RequestGeneration       create the local generation, dispatch submit job
    SubmitGeneration        call provider with Idempotency-Key, retries with Retry-After + backoff
    ApplyProviderUpdate     apply a provider generation snapshot (from webhook or poll); charges on success
    ReconcileUsage          (bonus) compare our provider-cost ledger with GET /v1/usage
  Infrastructure/
    Pixelforge/      PixelforgeClient (Http::), typed exceptions, webhook signature verifier
    Persistence/     Eloquent models
  Http/              thin controllers + Inertia pages; webhook controller outside CSRF
resources/js/Pages/  Generate, History, (bonus) Admin/Report, Credits
```

The dependency direction is Http → Application → Domain. Infrastructure implements Domain/Application interfaces.

## Data model

### Tables

| Table | Kind | Purpose |
|---|---|---|
| `ledger_entries` | append-only | Money movements in nanodollars: `charge` (user), `provider_cost`, and (bonus) `credit_purchase`, `hold`, `hold_release`. **Unique (`generation_id`, `type`)** for charge/provider_cost, so double-charging is impossible at the DB level. |
| `webhook_events` | append-only inbox | Raw Pixelforge events. **Unique `event_id`**: insert-or-ignore is the dedupe. Keeps `received_at`, `processed_at`, `delivery_attempt`. |
| `generations` | plain table | Current status, params, estimate min/max, actual cost, charge, image url, error. Updated only through the transition rule. |
| (bonus) `balances` | derived | The sum of a user's `ledger_entries`. |

### Transition rule (Domain)

- **Rank:** `queued`(0) < `processing`(1) < `succeeded` | `failed`(2, final).
- **Moving forward:** apply an update only if its rank is greater than the current rank.
- **Moving back:** never leave a final state. A late `processing` after `succeeded` is recorded in the inbox and ignored.
- **Charging:** done in the **same DB transaction** as the `succeeded` transition, with `lockForUpdate()` on the generation row.
  - **Cost:** computed from the generation's own `rates` (fixed at creation, not today's pricing).
  - **What to record:** the `provider_cost` and the `charge` = cost × 1.25, rounded up to the nanodollar.
- **Failed generations:** zero ledger entries.

### Flows

1. **Request.**
   - Validate and persist `generations` (status `queued`, local UUID).
   - Dispatch `SubmitGeneration`. The UUID is both the `Idempotency-Key` and `metadata.local_id`, so a webhook that arrives before the POST returns still finds its row.
2. **Submit (queued job).**
   - **429 / 503:** respect `Retry-After`, apply exponential backoff, and cap the attempts.
   - **Concurrency limit:** release the job back to the queue without spending an attempt, up to a time limit of about 10 minutes (DECISIONS.md #14).
   - **Daily limit, 400 or 422:** the generation goes to `failed` with a readable message and no charge.
3. **Webhook.**
   - Verify the HMAC on the **raw body** with `hash_equals` and a timestamp window of ±300 s.
   - Insert into the inbox; if it's a duplicate, return 200 and stop. A `ping` event is stored and answered, nothing else (DECISIONS.md #16).
   - Otherwise return 204 immediately and dispatch `ApplyProviderUpdate` with the event's generation snapshot.
4. **Poll fallback (scheduler, every minute).** Generations stuck in `queued`/`processing` longer than about 2 minutes are fetched with `GET /v1/generations/{id}` and go through the same `ApplyProviderUpdate`. One that never got a provider id is submitted again with the same `Idempotency-Key` (DECISIONS.md #15).
5. **UI.**
   - **Estimate:** shown before submit as a range (min–max × 1.25), computed on the server from `/v1/pricing`, cached for a few minutes (DECISIONS.md #17 and #18).
   - **History:** polls with Inertia partial reloads while anything is pending.

## Testing

- **Unit (Domain):**
  - Money arithmetic and rounding.
  - Pricing: the docs' worked example must give a max cost of `0.373875000`; with markup `0.467343750`.
  - Transition rule, including every out-of-order combination.
- **Feature:**
  - Request → submit (faked HTTP) → webhook succeeded → exactly one charge.
  - Duplicate webhook means one charge.
  - `processing` after `succeeded` leaves the state unchanged.
  - A webhook before the submit returns.
  - An invalid signature returns 400.
  - Old timestamps are rejected.
  - 503 then success, with the same Idempotency-Key.
  - 429 honours `Retry-After`.
  - `failed` means $0.
- **Manual against the real Pixelforge:** the keyword table in PLAN.md §5. The final check is that production provider costs equal `/v1/usage` `total.cost_usd` to the nanodollar.

## Environment

- **No PHP on the host:** develop in Docker with Laravel Sail (`web/compose.yaml`: PHP 8.5 and PostgreSQL 18). Run everything as `cd web && ./vendor/bin/sail ...`.
- **Starter:** the official Laravel 13 Vue starter kit (Inertia 3 + Vue 3 + TypeScript), with registration and login only, DECISIONS.md #0. Tests are PHPUnit classes.
- **Layout:** a monorepo (DECISIONS.md #13). The Laravel app lives in `web/`; the paths under "Layers" are relative to it.
- **Secrets:** Pixelforge keys and `whsec_` secrets live only in `.env`. Use one API key per environment: local (through a tunnel such as Expose, ngrok or Cloudflare Tunnel) and production.
- **Deploy:** isolated subdomain on the author's own server.
  - Own database, own `.env` and HTTPS.
  - `queue:work` under supervisor/systemd and `schedule:run` in cron.
  - Nothing shared with other apps on that host.
