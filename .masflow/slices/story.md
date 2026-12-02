# HU6 (draft, story C) — Deploy in an isolated subdomain with ~10 varied generations

> DRAFT, not active. Capability `CAP-OPS-01` · track `standard` · project `pixelforge` · light process.
> Sources: docs/PLAN.md §4 HU6 and §5, docs/ARCHITECTURE.md "Environment", docs/SPEC.md (Webhooks, Testing, Usage), core_architecture.md §1 and §4.

## Story

As the author, I want the repository to carry everything a short and safe deploy needs, so that I can put the
app on my own isolated subdomain, leave about 10 varied generations on it, and prove that production provider
costs equal Pixelforge's `/v1/usage` to the nanodollar.

**Constraint:** agents cannot reach the server. The Human deploys and runs the manual tests. Agents deliver
documents, example process files and CI from the repository only. No hosting detail is decided here: provider,
domain, paths and system user are placeholders.

## Acceptance criteria

- **AC1** A `README.md` at the repository root explains: what the app does; the money rules in two lines;
  local setup with Sail (no PHP on the host); how to run the tests; the queue worker and the scheduler;
  the webhook setup (tunnel locally, path `/webhooks/pixelforge`).
- **AC2** The README has a production deploy checklist with every item of plan.md "Checklist items".
- **AC3** `deploy/` holds an example worker process file and an example scheduler cron file, with placeholder
  paths and user only, and the README names both.
- **AC4** `docs/MANUAL_TESTS.md` is the checklist the Human runs against production: every row of
  docs/PLAN.md §5, the SPEC keywords `[blocked]`, `[overloaded]`, `[fail]`, `[succeed]`, `[slow]`,
  `[duplicate]`, about 10 varied generations, and the final check that the sum of `provider_cost` equals
  `/v1/usage` `total.cost_usd` to the nanodollar.
- **AC5** CI runs the suite on PostgreSQL (DECISIONS #19, board card CI-PGSQL), with the fake `PIXELFORGE_*`
  values coming only from `web/phpunit.xml`.
- **AC6** `web/.env.example` has production-relevant comments where needed, and no secret or real value.
- **AC7** Public-repository hygiene: no file of the story holds a hostname, an IP, a real path of the server,
  a key, a signing secret, a personal email or phone (core_architecture.md §1).
- **AC8** Every choice made in the story is a row in `DECISIONS.md`, written in the slice that applies it.
- **AC9 (Human task, not an agent gate)** The app is deployed, `docs/MANUAL_TESTS.md` is run and ticked,
  about 10 generations are left on it, and the reconciliation matches.

## Out of scope

- Any change to application behaviour (routes, jobs, throttles). A Human decision that needs one becomes its
  own slice or card.
- `compose.yaml` worker and scheduler services (board card MAP-2): the README tells how to run both by hand.
- HU7 (admin report, `ReconcileUsage`): the reconciliation here is a manual query plus one `curl`.

## Human decisions needed before this draft is activated

See plan.md "Pending Human decisions" (H1–H6 and the DECISIONS rows marked "Pending Human confirmation").
