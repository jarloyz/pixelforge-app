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
3. **Event-sourced core, light.** The generation lifecycle and the money are stored as **append-only events**, and current state is a projection of them. It is hand-rolled with plain Eloquent tables: no framework, nothing magic to explain. Use `spatie/laravel-event-sourcing` only if decided in DECISIONS.md.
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
    Generation/      GenerationStatus (enum with ordering), domain events, the state-transition rule
  Application/       use cases (one class each, single public method)
    RequestGeneration       create the local generation + GenerationRequested event, dispatch submit job
    SubmitGeneration        call provider with Idempotency-Key, retries with Retry-After + backoff
    ApplyProviderUpdate     apply a provider generation snapshot (from webhook or poll); emits events; charges on success
    ReconcileUsage          (bonus) compare our provider-cost ledger with GET /v1/usage
  Infrastructure/
    Pixelforge/      PixelforgeClient (Http::), typed exceptions, webhook signature verifier
    Persistence/     Eloquent models / projectors
  Http/              thin controllers + Inertia pages; webhook controller outside CSRF
resources/js/Pages/  Generate, History, (bonus) Admin/Report, Credits
```

The dependency direction is Http → Application → Domain. Infrastructure implements Domain/Application interfaces.

## Event model

### Tables

| Table | Kind | Purpose |
|---|---|---|
| `generation_events` | append-only | Stream per generation: `GenerationRequested`, `GenerationSubmitted`, `GenerationProcessing`, `GenerationSucceeded`, `GenerationFailed`. Payload JSON, `occurred_at`, sequence per generation. |
| `ledger_entries` | append-only | Money movements in nanodollars: `charge` (user), `provider_cost`, and (bonus) `credit_purchase`, `hold`, `hold_release`. **Unique (`generation_id`, `type`)** for charge/provider_cost, so double-charging is impossible at the DB level. |
| `webhook_events` | append-only inbox | Raw Pixelforge events. **Unique `event_id`**: insert-or-ignore is the dedupe. Keeps `received_at`, `processed_at`, `delivery_attempt`. |
| `generations` | projection (read model) | Current status, params, estimate min/max, actual cost, charge, image url, error. Rebuildable from `generation_events`. |
| (bonus) `balances` | projection | Rebuildable from `ledger_entries`. |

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
   - Validate, persist `generations` (status `queued`, local UUID) and append `GenerationRequested`.
   - Dispatch `SubmitGeneration`. The UUID is both the `Idempotency-Key` and `metadata.local_id`, so a webhook that arrives before the POST returns still finds its row.
2. **Submit (queued job).**
   - **429 / 503:** respect `Retry-After`, apply exponential backoff, and cap the attempts.
   - **Concurrency limit:** release the job back to the queue.
   - **Daily limit, 400 or 422:** the generation goes to `failed` with a readable message and no charge.
3. **Webhook.**
   - Verify the HMAC on the **raw body** with `hash_equals` and a timestamp window of ±300 s.
   - Insert into the inbox; if it's a duplicate, return 200 and stop.
   - Otherwise return 204 immediately and dispatch `ApplyProviderUpdate` with the event's generation snapshot.
4. **Poll fallback (scheduler, every minute).** Generations stuck in `queued`/`processing` longer than about 2 minutes are fetched with `GET /v1/generations/{id}` and go through the same `ApplyProviderUpdate`.
5. **UI.**
   - **Estimate:** shown before submit as a range (min–max × 1.25), computed from `/v1/pricing`, cached for a few minutes.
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

- **No PHP on the host:** develop in Docker (Laravel Sail or a compose file with PHP 8.4, PostgreSQL, a queue worker and a scheduler).
- **Starter (pending decision, see DECISIONS.md #0):**
  - **Jetstream (Inertia stack):** login, profile and 2FA already wired, but it brings teams and API-token features to explain or disable.
  - **Laravel 12 Vue starter kit:** Inertia + Vue 3 + TS, the current official replacement, and leaner.
  - Verify Jetstream's support for the installed Laravel version before choosing it.
- **Secrets:** Pixelforge keys and `whsec_` secrets live only in `.env`. Use one API key per environment: local (through a tunnel such as Expose, ngrok or Cloudflare Tunnel) and production.
- **Deploy:** isolated subdomain on the author's own server.
  - Own database, own `.env` and HTTPS.
  - `queue:work` under supervisor/systemd and `schedule:run` in cron.
  - Nothing shared with other apps on that host.
