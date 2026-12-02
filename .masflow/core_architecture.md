# Core Architecture & Infrastructure — pixelforge-app

> **Agents**: Read this file to understand the environment you are working in. DO NOT violate the rules and constraints defined here.
> This file is a summary. The sources of truth are `docs/SPEC.md` (assessment + Pixelforge API), `docs/ARCHITECTURE.md` (layers, data model, transition rule, tests), `docs/PLAN.md` (money maths, stories HU1–HU8, manual tests) and `DECISIONS.md` (choices). Cite their sections in plans and specs instead of copying them. If they disagree, stop with `needs_human`.

## 1. Project Infrastructure
- **What it is:** a take-home assessment. The author walks through the code and extends it live in an interview, so every line must be explainable. Small and exact beats big and approximate.
- **Workspace:** a monorepo (DECISIONS.md #13). The repository root holds `docs/`, `DECISIONS.md` and `.masflow/`; the Laravel app lives in `web/`. The starter kit is already scaffolded there; HU1 adds the Pixelforge config and client on top. Paths such as `app/Domain` below are relative to `web/`.
- **Local env:** Docker only (Laravel Sail or the project's compose file). No PHP or Composer on the host. Services: app, PostgreSQL, a queue worker and a scheduler.
- **Git:** the Human runs `git init`, reviews every diff and approves every commit. Agents never push and never merge to `main`.
- **Public repository:** no `.env`, API keys or `whsec_` secrets; no server hostnames; nothing about the author's other projects; no personal email or phone.
- **Deployment (HU6):** an isolated subdomain with its own database, its own `.env` and HTTPS; `queue:work` under supervisor/systemd and `schedule:run` in cron; one Pixelforge API key used only by production.

## 2. Tech Stack & Versions
- **Backend:** Laravel 13 on PHP 8.5 (Sail), PostgreSQL 18, PHPUnit 12 (test classes, not Pest), Pint, Larastan. The `database` queue driver unless DECISIONS.md says otherwise.
- **Frontend:** Inertia 3 + Vue 3 + TypeScript + Tailwind 4. Frontend routes come from Wayfinder (generated), not hand-written URLs.
- **Starter kit:** the official Laravel 13 Vue starter kit, already scaffolded in `web/`, with registration and login only (DECISIONS.md #0). Auth backend is Fortify. Do not re-add email verification, 2FA, passkeys or password confirmation.
- **Packages:** none that is not justified in DECISIONS.md.

## 3. Design Patterns & Architecture
- **Layers** (ARCHITECTURE.md "Layers"): `app/Domain` (pure PHP, no facades) ← `app/Application` (one use case per class, one public method) ← `app/Http` (thin controllers, Inertia pages). `app/Infrastructure` implements the provider boundary (`PixelforgeClient`, signature verifier) and persistence.
- **Provider boundary:** an interface (`ImageProvider`) so tests fake it. No interface where there is one implementation and no test seam.
- **State:** `queued`(0) < `processing`(1) < `succeeded` | `failed`(2, final). One transition rule in the Domain; webhook and poll go through the same `ApplyProviderUpdate`.
- **Storage** (ARCHITECTURE.md "Data model"): `generations` is a plain table with a status column; `webhook_events` inbox (unique `event_id`) and `ledger_entries` (unique `generation_id` + `type`; there is no `charges` table) are append-only. No event sourcing and no `generation_events` table (DECISIONS.md #11).

## 4. Strict Coding Rules (For Guard & Executors)
1. **Money is integer nanodollars** (`bigint`, `Money` value object). No `float` for money, rates or tokens × rates, in the database, PHP or JS. Provider rates are decimal strings and are parsed exactly. Format only at the presentation layer.
2. **TDD:** the failing test is written first. Money and state transitions have unit tests. Every provider misbehaviour (`[fail]`, `[duplicate]`, out-of-order events, 429, 503, bad signature, old timestamp) has a feature test with `Http::fake()`. Tests never call Pixelforge.
3. **Idempotency:** webhook event ids are unique (insert-or-ignore). The `Idempotency-Key` is the local UUID, created before the POST and also sent as `metadata.local_id`. A retry sends exactly the same parameters. A charge is unique per generation, enforced by the database.
4. **Final states never change.** A late `processing` after `succeeded` or `failed` is stored in the inbox and ignored.
5. **Charge and transition are one transaction**, with `lockForUpdate()` on the generation row. Cost uses the generation's own `rates`, never today's `/v1/pricing`. A failed generation has zero ledger entries.
6. **Webhook:** verify the HMAC on the raw body with `hash_equals` and a ±300 s window before any decoding; answer fast and do the work in a queued job; the route is outside CSRF.
7. **Submit:** a queued job that respects `Retry-After`, backs off, caps attempts, and branches on the error `code` (three different errors share status 429).
8. **Business rules live in `app/Domain`**, never in controllers or Vue components. The client only previews; the server is the source of truth for the estimate and the charge.
9. **Plain code:** explicit over clever. No abstraction, trait, macro or package the author could not explain line by line.
10. **Secrets:** Pixelforge keys and `whsec_` secrets only in `.env`, read through `config/services.php`. Never in code, tests, logs, fixtures or `.masflow/`.
11. **Decisions:** a choice missing from DECISIONS.md belongs to the Human (`needs_human`). When it is made, DECISIONS.md is updated in the same slice.
12. **Scope:** HU1–HU6 first; HU7–HU8 (bonus) only when everything else passes.
