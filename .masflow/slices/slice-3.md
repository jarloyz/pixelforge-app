# Slice 3 — README and manual production checklist   (HU6 draft · pixelforge · docs · risk: low)

- **Create/modify:**
  - `/home/jarloyz/estudio/pixelforge-app/README.md` (create, or replace if one exists) — brief, in English.
    Sections, in this order:
    1. What it is: one paragraph, with links to `docs/SPEC.md`, `docs/ARCHITECTURE.md`, `DECISIONS.md`.
    2. Money rules, two lines: integer nanodollars; charge = provider cost × 1.25 rounded up, exactly once,
       failed = $0 (DECISIONS #1, #2, #6).
    3. Local setup with Sail, no PHP on the host: first `composer install` through the Sail Composer Docker
       image, copy `.env.example`, `sail up -d`, `key:generate`, `migrate`, `npm install`, `npm run dev`.
    4. Tests: `./vendor/bin/sail artisan test` and `./vendor/bin/sail composer ci:check`; they run on
       PostgreSQL and never call Pixelforge.
    5. Queue worker and scheduler locally: `sail artisan queue:work` and `sail artisan schedule:work`, each
       in its own terminal (compose has no service for them); what breaks without each one.
    6. Webhooks: tunnel locally (Expose, ngrok or Cloudflare Tunnel), URL `<tunnel-url>/webhooks/pixelforge`
       in the Pixelforge dashboard, key and signing secret in `.env`, one key per environment.
    7. Production deploy checklist: every item of plan.md "Checklist items" as a tick list, naming the
       files of slice 1 under `deploy/` and the placeholders to replace.
    8. After deploying: link to `docs/MANUAL_TESTS.md`.
  - `/home/jarloyz/estudio/pixelforge-app/docs/MANUAL_TESTS.md` (create) — the tick list the Human runs
    against production:
    - Before: register a user, reach the Generate page, "Send test event" answers 2xx.
    - A table of about 10 generations (prompt keyword, size, quality, reference images, expected result),
      covering all three sizes and qualities, 0, 1 and 4 reference images, one prompt with an emoji
      (DECISIONS #17), one with no keyword, and the rows of docs/PLAN.md §5: `[blocked]`, `[overloaded]`,
      `[fail]`, `[duplicate]`, `[slow]`, four at once (three `[slow]` plus one), and an event resent from
      the dashboard. Use `[succeed]` on the rows that must end well.
    - For `[duplicate]`: the query that shows exactly one `charge` and one `provider_cost` row for that
      generation.
    - Final reconciliation: the query that sums `provider_cost` in nanodollars, the `curl` to
      `GET /v1/usage` with `start_date`/`end_date`, and how to compare (remove the dot from
      `total.cost_usd`: nine decimals are nanodollars). Then the causes of a mismatch: the production key
      used outside production, rows still pending, a DECISIONS #59 warning in the log, a date range that
      misses a UTC day (billing day is `completed_at`).

- **Read before editing:**
  - `/home/jarloyz/estudio/pixelforge-app/docs/PLAN.md` §5 (lines 97-108) and
    `/home/jarloyz/estudio/pixelforge-app/docs/SPEC.md` (Testing keywords, Usage, Webhooks "Local development").
  - `/home/jarloyz/estudio/pixelforge-app/web/compose.yaml` — the Sail PHP runtime (for the Composer image
    tag) and the app port, so the local URL in the README is the real one.
  - `/home/jarloyz/estudio/pixelforge-app/web/database/migrations/` — the migration that creates
    `ledger_entries`: exact column names for the amount, the type and the generation id.
  - `/home/jarloyz/estudio/pixelforge-app/web/routes/web.php` — the paths of the Generate and History pages.
  - `/home/jarloyz/estudio/pixelforge-app/deploy/` — the file names slice 1 delivered.
  - `/home/jarloyz/estudio/pixelforge-app/DECISIONS.md` rows #14, #16, #37, #43, #51, #53, #59, #63.

- **Checks (no PHPUnit test):**
  - `check_readme_sections` (AC1): the eight sections exist; every command is one that exists in
    `web/composer.json` scripts or is a plain `artisan`/`npm` command.
  - `check_deploy_checklist_items` (AC2): each item of plan.md "Checklist items" appears once.
  - `check_manual_tests_rows` (AC4): the six keywords, the two non-keyword rows of PLAN.md §5 and the
    reconciliation step are all present; the SQL uses the real column names.
  - `check_public_hygiene` (AC7): no hostname other than `pixelforge.promptedit.dev` and `localhost`, no IP,
    no email, no phone, no key; placeholders are `<your-domain>`, `<tunnel-url>`, `/path/to/...`.

- **Invariants & edge cases:**
  - Expected results must match the app, not only PLAN.md: submit is a queued job, so `[blocked]` and an
    exhausted `[overloaded]` leave a local row in `failed` with a readable message, $0 and no ledger row;
    "nothing created" means at Pixelforge. `[overloaded]` takes about a minute (5 attempts, DECISIONS #37,
    #43). The fourth concurrent generation waits up to 10 minutes (#14). Submitting is limited to 10 per
    minute per user (#51).
  - Money is shown and compared as exact strings or integers; no rounding and no `float` in any example.
  - The `curl` reads the key from an environment variable; no example shows a key or a signing secret, and
    the text never writes the secret's prefix followed by characters.
  - Do not restate DECISIONS.md or ARCHITECTURE.md: link to them. The README stays short (PLAN.md §7).
  - `config:cache` means `env()` is read only from config files; say that `.env` changes need
    `config:cache` again and `queue:restart`.
  - Do not name a hosting provider, a domain or a web server product as chosen.

- **Done when:** both files exist, the four checks pass, and a reader with Docker only can follow the README
  from clone to a local generation.
