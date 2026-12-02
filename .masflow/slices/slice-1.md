# Slice 1 — Example process files and `.env.example` comments   (HU6 draft · pixelforge · ops config · risk: low)

Needs Human answers H2 and H4 (plan.md). The text below assumes the recommended options.

- **Create/modify:**
  - `/home/jarloyz/estudio/pixelforge-app/deploy/supervisor-pixelforge-worker.conf` — one supervisor
    `[program:pixelforge-worker]` that runs `php artisan queue:work database` from the app directory.
    Contract: `directory=/path/to/pixelforge-app/web`, `user=<deploy-user>`, `autostart`, `autorestart`,
    `numprocs=1`, `stopasgroup`, `killasgroup`, a `stopwaitsecs` longer than the longest job run,
    `--max-time=3600`, stdout to `/path/to/pixelforge-app/web/storage/logs/worker.log`.
    A short comment header says what to replace and how to load it (`supervisorctl reread`, `update`).
  - `/home/jarloyz/estudio/pixelforge-app/deploy/pixelforge-scheduler.cron` — one cron line,
    `* * * * * cd /path/to/pixelforge-app/web && php artisan schedule:run >> /dev/null 2>&1`, with a comment
    saying it goes in the crontab of `<deploy-user>` and that it runs `generations:poll-stuck` every minute.
  - `/home/jarloyz/estudio/pixelforge-app/web/.env.example` — comments only, above the keys they explain:
    production values for `APP_ENV`, `APP_DEBUG`, `APP_URL` (https), `LOG_STACK`/`LOG_LEVEL` (H2), and
    "one key per environment; never commit real values" above the `PIXELFORGE_*` block. No key added,
    removed or given a value; local defaults stay as they are.
  - `/home/jarloyz/estudio/pixelforge-app/DECISIONS.md` — new rows from #65 on, one per answered decision:
    worker under supervisor with N processes and scheduler in cron (H4); production log channel and level
    (H2); and the Human's answers to H3, H5, H6 when they change or confirm something. Same table format.

- **Read before editing:**
  - `/home/jarloyz/estudio/pixelforge-app/web/app/Application/SubmitGeneration.php` and
    `/home/jarloyz/estudio/pixelforge-app/web/app/Application/ApplyProviderUpdate.php` — whether the jobs
    declare `$tries`, `$timeout`, `$backoff` or a queue name; the worker command must not contradict them.
  - `/home/jarloyz/estudio/pixelforge-app/web/routes/console.php` — what the scheduler runs.
  - `/home/jarloyz/estudio/pixelforge-app/web/config/queue.php` — the `database` connection's `retry_after`.
  - `/home/jarloyz/estudio/pixelforge-app/web/config/logging.php` — the env names of the `daily` channel.
  - `/home/jarloyz/estudio/pixelforge-app/DECISIONS.md` rows #22, #44, #52, #53, #61.

- **Checks (no PHPUnit test in this slice):**
  - `check_deploy_files_placeholders` (AC3): both files contain only `/path/to/...` paths and
    `<deploy-user>`; no absolute path of this machine, no hostname, no IP.
  - `check_env_example_no_values` (AC6): `PIXELFORGE_API_KEY=` and `PIXELFORGE_WEBHOOK_SECRET=` are still
    empty, `PIXELFORGE_BASE_URL` unchanged (DECISIONS #20), and a diff of the file shows comment lines only.
  - `check_public_hygiene` (AC7): the slice files have no email address, no phone, no key-like string.
  - `check_decisions_rows` (AC8): each new row has the four columns and a number not used before.
  - Tier 1: `masflow.py related-tests --only web/.env.example` (a config test reads this file).

- **Invariants & edge cases:**
  - Do not pass `--tries` or `--backoff` to `queue:work`: `SubmitGeneration` counts its own attempts and
    re-dispatches itself (DECISIONS #44). If a job class does declare `$tries`, leave it to the class.
  - `--timeout` (if set) must be below the connection's `retry_after`, and above the client's 5 s + 15 s
    timeouts (DECISIONS #22). `stopwaitsecs` must be above `--timeout`, so a deploy never kills a job
    between the provider's answer and the database write.
  - The scheduler entry is `schedule:run` from cron, not `schedule:work`.
  - The existing `PixelforgeConfigTest` asserts the shape of `.env.example`; a comment must not look like an
    assignment of a `PIXELFORGE_*` key (no `# PIXELFORGE_API_KEY=value` example line).
  - Never read any `.env` file. Never write a real domain: `<your-domain>` only.
  - If the Human chose systemd (H4), deliver `deploy/pixelforge-worker.service` with the same contract
    (`WorkingDirectory`, `User`, `Restart=always`, `TimeoutStopSec`) instead of the supervisor file, and
    report the changed file name so slice 3 names it.

- **Done when:** the two `deploy/` files exist with placeholders only; `.env.example` differs from `main`
  by comment lines only; DECISIONS.md has the new rows; the related tests of `.env.example` are green.
