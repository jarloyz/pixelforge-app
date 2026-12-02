# HU6 (draft) — Technical Plan

**Approach:** no application code changes. Three additive slices: example process files and `.env.example`
comments; CI on PostgreSQL; README plus the manual production checklist. Nothing has a PHPUnit test: each AC
is proved by a named document check (precedent: HU1 AC16) or by the CI run. core_architecture.md §1
(public repository, deployment) and §4.10–§4.12 apply. No `test_groups` entry is needed (R4): the story adds
no test.

### Slices
| # | Title | Project | Layer | Executor | Depends on | Wave | Risk | AC | Status | Branch | Retries |
|---|---|---|---|---|---|---|---|---|---|---|---|
| 1 | Example process files and `.env.example` comments | pixelforge | ops config | executor | — | 1 | low | AC3 AC6 AC7 AC8 | pending | — | 0 |
| 2 | CI on PostgreSQL | pixelforge | CI | executor | 1 (shares DECISIONS.md) | 2 | low | AC5 AC8 | pending | — | 0 |
| 3 | README and manual production checklist | pixelforge | docs | executor | 1 | 2 | low | AC1 AC2 AC4 AC7 | pending | — | 0 |

### AC Traceability
| AC | Slice | Check |
|---|---|---|
| AC1, AC2 | 3 | `check_readme_sections`, `check_deploy_checklist_items` |
| AC3 | 1 | `check_deploy_files_placeholders` |
| AC4 | 3 | `check_manual_tests_rows` |
| AC5 | 2 | `check_workflow_yaml`; the Human sees the first green Actions run after pushing |
| AC6 | 1 | `check_env_example_no_values` |
| AC7 | 1, 3 | `check_public_hygiene` |
| AC8 | 1, 2 | `check_decisions_rows` |
| AC9 | — | Human task |

### Checklist items (AC2)
Own database and database user · own `.env` copied from `.env.example` · `APP_KEY` generated once ·
`APP_ENV=production` · `APP_DEBUG=false` · `APP_URL` with `https://` · `LOG_LEVEL` (H2) · web root is
`web/public` · `storage/` and `bootstrap/cache/` writable · `composer install --no-dev --optimize-autoloader` ·
`npm ci && npm run build` (after Composer: the build generates Wayfinder routes with PHP) ·
`php artisan migrate --force` · `config:cache` · `route:cache` · `queue:work` under supervisor or systemd ·
`php artisan queue:restart` after every deploy · `* * * * * php artisan schedule:run` cron · HTTPS ·
server clock synchronised (the signature window is ±300 s, DECISIONS #53) · production-only Pixelforge key and
webhook signing secret · webhook URL set in the Pixelforge dashboard as the exact final `https://` URL
(Pixelforge follows no redirect) · "Send test event" answers 2xx (DECISIONS #16).

### Pending Human decisions (answer before activation)
- **H1 CI location.** GitHub only runs workflows in `.github/workflows/` at the repository root, so
  `web/.github/workflows/tests.yml` has never run in this monorepo. Recommended: move it to the root with
  `working-directory: web` (in line with DECISIONS #13), and PHP 8.5 to match Sail (the file says 8.3).
- **H2 Production log channel:** `daily` (recommended, bounded files) or `single`; and `LOG_LEVEL`
  (recommended `warning`; the #55 and #59 warnings must stay visible).
- **H3 Webhook throttle (DECISIONS #52, "no throttle").** Recommended: keep it. A throttle would turn real
  Pixelforge bursts into retries. Adding one is a code change: its own high-risk slice, not in this draft.
- **H4 Worker supervisor:** supervisor (recommended, delivered) or a systemd unit; and 1 worker process
  (recommended, what local runs used) or more.
- **H5 Open registration with one shared key** (board GLOBAL-SPEND-CAP, 500 generations per day): accept for
  the review period, or build a cap first (a new story).
- **H6 Mail:** `MAIL_MAILER=log` means password-reset links only reach the log. Accept or configure a mailer.
- **DECISIONS rows marked "Pending Human confirmation":** #43 (1 h `Retry-After` bound), #58, #59, #61, #62,
  #63, #64.

### Risks & Rollback
- CI cannot be run by an agent → slice 2 is proved by a YAML parse and by the Human's first Actions run;
  rollback is reverting one commit.
- Example files copied without editing placeholders → every placeholder uses one visible form
  (`/path/to/...`, `<your-domain>`, `<deploy-user>`) and the README lists them.
- Reconciliation off by a generation → MANUAL_TESTS lists the known causes (key used outside production,
  pending rows, DECISIONS #59, UTC day range).
- The whole story is additive: rollback is reverting its commits; no data or behaviour changes.
