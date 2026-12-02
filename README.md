# Pixelforge app

A Laravel 13 + Vue (Inertia) app where registered users generate images through the Pixelforge API and are charged the provider cost plus 25%, exactly once. The user sees an estimate before submitting, follows the status on the History page, and every money movement is written to an append-only ledger.

- Assessment and API: [docs/SPEC.md](docs/SPEC.md)
- Layers, data model, transition rule, tests: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)
- Every choice and why: [DECISIONS.md](DECISIONS.md)

The Laravel app lives in `web/`. Run every command below from there unless it says otherwise.

## Money rules

- Money is stored as integer nanodollars (1 USD = 1,000,000,000); there is no `float` anywhere (DECISIONS #1).
- Charge = provider cost × 1.25, rounded up to the nanodollar, written once per generation on success (the database enforces it, #6). A failed generation costs the user $0 (#2).

## Local setup (Docker only, no PHP on the host)

1. Install the PHP dependencies once, with the Sail Composer image (it creates `vendor/`, which holds Sail):

   ```bash
   cd web
   docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/var/www/html" -w /var/www/html \
     laravelsail/php84-composer:latest composer install --ignore-platform-reqs
   ```

2. Create the environment file and start the containers (PHP 8.5 and PostgreSQL 18):

   ```bash
   cp .env.example .env
   ./vendor/bin/sail up -d
   ```

3. Set the key, create the tables and build the front end:

   ```bash
   ./vendor/bin/sail artisan key:generate
   ./vendor/bin/sail artisan migrate
   ./vendor/bin/sail npm install
   ./vendor/bin/sail npm run dev
   ```

4. Put your **development** Pixelforge key in `.env` as `PIXELFORGE_API_KEY` and the signing secret of its webhook as `PIXELFORGE_WEBHOOK_SECRET` (see Webhooks below). Never commit `.env`.

The app answers on `http://localhost` (the `APP_PORT` default of `compose.yaml` is 80; set `APP_PORT` in `.env` to change it). Register a user, then open `/generate` to create an image and `/history` to follow it.

## Tests

```bash
./vendor/bin/sail artisan test
./vendor/bin/sail composer ci:check   # front-end checks, PHPStan, Pint and the test suite
```

They run on PostgreSQL (the `testing` database that Sail creates) and never call Pixelforge: HTTP is faked and `phpunit.xml` forces fake `PIXELFORGE_*` values (DECISIONS #39). The same checks run in CI: `.github/workflows/tests.yml`.

## Queue worker and scheduler (local)

`compose.yaml` has no service for either, so start each one in its own terminal:

```bash
./vendor/bin/sail artisan queue:work
./vendor/bin/sail artisan schedule:work
```

- Without `queue:work`, a submitted generation stays queued locally: the submit is a queued job and nothing is sent to Pixelforge.
- Without `schedule:work`, `generations:poll-stuck` never runs (every minute), so a lost webhook is never recovered by polling.

## Webhooks

Pixelforge rejects private and loopback webhook URLs, so locally you need a tunnel (Expose, ngrok or Cloudflare Tunnel) pointing at the app.

1. Start the tunnel and copy its public URL.
2. In the Pixelforge dashboard, set the webhook URL of your **development** key to `<tunnel-url>/webhooks/pixelforge`.
3. Copy that key's signing secret into `PIXELFORGE_WEBHOOK_SECRET` in `.env`. Use one key and one secret per environment: the key you use locally must not be the production key.
4. "Send test event" in the dashboard must answer 2xx (DECISIONS #16).

The route is `POST /webhooks/pixelforge`, outside the `web` group: no session and no CSRF (#52).

## Production deploy checklist

Copy `deploy/supervisor-pixelforge-worker.conf` and `deploy/pixelforge-scheduler.cron` and replace their placeholders: `/path/to/pixelforge-app` (where you cloned the repo), `<deploy-user>` (the Unix user that runs the app) and, in `.env`, `<your-domain>`.

- [ ] Own database and database user (PostgreSQL), not shared with another app.
- [ ] Own `.env` copied from `.env.example`; real values only on the server.
- [ ] `.env` owned by the deploy user with `chmod 600 .env`.
- [ ] `<deploy-user>` is a regular user, not root.
- [ ] `APP_KEY` generated once (`php artisan key:generate`) and kept: changing it logs everyone out.
- [ ] `APP_ENV=production` and `APP_DEBUG=false`.
- [ ] `APP_URL=https://<your-domain>`.
- [ ] `LOG_STACK=daily` and `LOG_LEVEL=warning` (DECISIONS #66; the money and state warnings must stay visible).
- [ ] Web root is `web/public`.
- [ ] `storage/` and `bootstrap/cache/` writable by the deploy user.
- [ ] `composer install --no-dev --optimize-autoloader`
- [ ] `npm ci && npm run build`, after Composer: the build generates the Wayfinder routes with PHP.
- [ ] `php artisan migrate --force`
- [ ] `php artisan config:cache` and `php artisan route:cache`. With the config cached, `env()` is read only from config files: after any `.env` change run `config:cache` again and `queue:restart`.
- [ ] `queue:work` under supervisor, from `deploy/supervisor-pixelforge-worker.conf` (one process, DECISIONS #68). Copy it to `/etc/supervisor/conf.d/`, then `supervisorctl reread && supervisorctl update`.
- [ ] `php artisan queue:restart` after every deploy, so the worker loads the new code.
- [ ] `* * * * * php artisan schedule:run` in cron, from `deploy/pixelforge-scheduler.cron` (DECISIONS #69). Use cron, not `schedule:work`.
- [ ] HTTPS on the site.
- [ ] Server clock synchronised (NTP): the webhook signature window is ±300 s (DECISIONS #53).
- [ ] A production-only Pixelforge key and webhook signing secret in the server's `.env`.
- [ ] Webhook URL in the Pixelforge dashboard is the exact final `https://<your-domain>/webhooks/pixelforge`; Pixelforge follows no redirect, so `http://` or a `www` redirect would fail.
- [ ] "Send test event" in the dashboard answers 2xx (DECISIONS #16).

### Accepted risks for the review period

- Registration is open and every user shares one provider key; `generations.store` is limited to 10 per minute per user to protect the 500-per-day limit (DECISIONS #70). Revisit before real users.
- `MAIL_MAILER=log`: Laravel's `log` mail transport writes the email at `debug` level, and production runs with `LOG_LEVEL=warning`, so password-reset emails are not delivered anywhere (DECISIONS #71). To read one while testing, set `LOG_LEVEL=debug` temporarily.

## After deploying

Run the manual checks in [docs/MANUAL_TESTS.md](docs/MANUAL_TESTS.md) against production and reconcile the costs with Pixelforge.
