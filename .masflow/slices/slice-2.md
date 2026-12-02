# Slice 2 — CI on PostgreSQL   (HU6 draft · pixelforge · CI · risk: low)

Board card CI-PGSQL. Needs Human answer H1 (plan.md). The text below assumes the recommended option:
the workflow moves to the repository root. If the Human refuses the move, edit
`web/.github/workflows/tests.yml` in place with the same service and env, and say in the result that
GitHub will not run it from there.

- **Create/modify:**
  - `/home/jarloyz/estudio/pixelforge-app/.github/workflows/tests.yml` — the current workflow, moved, plus:
    - `defaults.run.working-directory: web` for every `run` step;
    - a `services.pgsql` container: image `postgres:18` (same major as Sail, DECISIONS #19), a throwaway
      CI-only database, user and password, port `5432:5432`, and a `pg_isready` health check so the steps
      wait for it;
    - job-level `env` with `DB_CONNECTION=pgsql`, `DB_HOST=127.0.0.1`, `DB_PORT=5432` and the same database,
      user and password as the service;
    - `php-version: '8.5'` (matches Sail; the file says 8.3).
    Keep: the trigger (`push` to `main`, `pull_request`), `permissions: contents: read`, the pinned action
    SHAs, `persist-credentials: false`, the steps `composer setup` and `composer ci:check`.
  - `/home/jarloyz/estudio/pixelforge-app/web/.github/workflows/tests.yml` — deleted (moved).
  - `/home/jarloyz/estudio/pixelforge-app/DECISIONS.md` — one new row: CI runs from the repository root with
    `working-directory: web`, on PostgreSQL 18 and PHP 8.5; why (GitHub ignores workflows outside the root;
    same engine as production, #19).
  - `/home/jarloyz/estudio/pixelforge-app/.masflow/board.md` is NOT edited here (the documenter moves the
    CI-PGSQL card).

- **Read before editing:**
  - `/home/jarloyz/estudio/pixelforge-app/web/.github/workflows/tests.yml` — the file to move.
  - `/home/jarloyz/estudio/pixelforge-app/web/phpunit.xml` — which `DB_*` and `PIXELFORGE_*` values it sets
    and whether any has `force="true"`.
  - `/home/jarloyz/estudio/pixelforge-app/web/compose.yaml` — the PostgreSQL image tag and PHP runtime Sail
    uses, to match both.
  - `/home/jarloyz/estudio/pixelforge-app/web/composer.json` `scripts.setup` and `scripts.ci:check`.
  - `/home/jarloyz/estudio/pixelforge-app/web/.env.example` lines 23-28 — `composer setup` copies it to
    `.env`, so without the job-level `env` the migrate step would look for a host named `pgsql`.

- **Checks:**
  - `check_workflow_yaml` (AC5): the new file parses as YAML (for example with
    `node -e` and the `yaml` package if present, or `python3 -c "import yaml,sys; yaml.safe_load(open(sys.argv[1]))"`),
    has `services.pgsql`, and has no `PIXELFORGE_` string.
  - `check_decisions_rows` (AC8): the new row exists with a number not used before.
  - No test run is part of this slice. The real proof is the first Actions run, which only the Human can
    trigger by pushing: say so in the result.

- **Invariants & edge cases:**
  - Database name: `composer setup` runs `php artisan migrate --force` against the job-level `DB_DATABASE`,
    then PHPUnit runs. A `<env>` in `phpunit.xml` without `force="true"` does not override a variable that
    already exists in the job environment; with `force="true"` it does. The service's `POSTGRES_DB` and the
    job-level `DB_DATABASE` must both be the database the tests end up using. If `phpunit.xml` forces a
    different name than the one migrated by `composer setup`, add one step that creates it with `psql`
    rather than changing `phpunit.xml`.
  - Real environment variables win over `.env` in Laravel, which is why job-level `env` is enough and the
    workflow never edits `.env`.
  - No `PIXELFORGE_*` variable and no secret in the workflow: tests get fake values from `phpunit.xml`
    (DECISIONS #39) and `Http::preventStrayRequests()` is global.
  - The service credentials are throwaway values that exist only inside the CI container; put a one-line
    comment saying so, and do not reuse the Sail values' wording as if they were secrets.
  - Do not add caching, a matrix, deploy steps or new actions: every line must be explainable.
  - If `web/.github/` holds any other workflow, do not move it: report its path in the result so the Human
    decides.

- **Done when:** the root workflow exists and parses, the `web/` copy is gone, DECISIONS.md has the row, and
  the result states that the green run is pending the Human's push.
