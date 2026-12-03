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

## Production deploy (Docker Compose)

Production runs four containers from `web/compose.prod.yaml`, all with `restart: unless-stopped`, so they come back after a crash or a server reboot without any manual command:

| Service | What it runs |
|---|---|
| `app` | nginx + PHP-FPM (`serversideup/php:8.5-fpm-nginx`), published only on `127.0.0.1:APP_HTTP_PORT` (default 8080). On start it runs the migrations and caches config, routes, views and events. |
| `worker` | `php artisan queue:work` (one process, no `--tries`: the submit job counts its own attempts, DECISIONS #44) |
| `scheduler` | `php artisan schedule:work`, which runs `generations:poll-stuck` every minute |
| `pgsql` | PostgreSQL 18, data in the `pgdata` volume |

The image is built from `web/Dockerfile`; the frontend is built inside it.

### First time on the server

1. Install Docker with the Compose plugin and clone the repository.
2. `cp web/.env.example web/.env`, then `chmod 600 web/.env`, and set at least:
   - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<your-domain>`
   - `APP_KEY`: generate it once with `echo "base64:$(openssl rand -base64 32)"` and paste the output. Keep it: changing it logs everyone out.
   - `DB_HOST=pgsql` and your own `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` (the `pgsql` container is created with these).
   - `LOG_STACK=daily`, `LOG_LEVEL=warning` (DECISIONS #66).
   - `SESSION_SECURE_COOKIE=true` (the site is served only over HTTPS).
   - A production-only `PIXELFORGE_API_KEY` and `PIXELFORGE_WEBHOOK_SECRET`, never the ones you use locally.
   - Optionally `APP_HTTP_PORT` if 8080 is taken.
3. Run `./deploy/deploy.sh`.
4. Expose it over HTTPS, one of:
   - **Cloudflare Tunnel** (the domain's DNS must be on Cloudflare; no open ports): create a tunnel in Cloudflare Zero Trust, add a public hostname `<your-domain>` whose service is `http://app:8080`, put its token in `CLOUDFLARE_TUNNEL_TOKEN` and set `COMPOSE_PROFILES=tunnel` in `web/.env`, then run `./deploy/deploy.sh` again. The `cloudflared` container starts and restarts with the others.
   - **Your own reverse proxy** (Caddy, Traefik or nginx) in front of `APP_HTTP_PORT` with HTTPS for `<your-domain>`.
5. In the Pixelforge dashboard set the webhook URL of the production key to the exact `https://<your-domain>/webhooks/pixelforge`: Pixelforge follows no redirect, so `http://` or a `www` redirect fails. "Send test event" must answer 2xx (DECISIONS #16).

### Every later deploy

```bash
./deploy/deploy.sh
```

It pulls `main`, rebuilds the image and recreates the containers; migrations and caches run on start. After changing only `web/.env`, run `docker compose -f web/compose.prod.yaml up -d` to recreate the containers with the new values.

### Checklist

- [ ] Server clock synchronised (NTP): the webhook signature window is ±300 s (DECISIONS #53).
- [ ] `web/.env` is `chmod 600` and never committed.
- [ ] HTTPS terminates at Cloudflare (tunnel) or at your reverse proxy in front of `APP_HTTP_PORT`.
- [ ] `docker compose -f web/compose.prod.yaml ps` shows all services healthy (four, five with the tunnel).
- [ ] Logs: `docker compose -f web/compose.prod.yaml logs worker` (container output); the app log files are in the `storage` volume under `storage/logs/`.

### Accepted risks for the review period

- Registration is open and every user shares one provider key; `generations.store` is limited to 10 per minute per user to protect the 500-per-day limit (DECISIONS #70). Revisit before real users.
- `MAIL_MAILER=log`: Laravel's `log` mail transport writes the email at `debug` level, and production runs with `LOG_LEVEL=warning`, so password-reset emails are not delivered anywhere (DECISIONS #71). To read one while testing, set `LOG_LEVEL=debug` temporarily.
- Reconciliation: the production key was also used on 2026-12-02 (UTC), before this deploy, for 2 generations ($0.024675000) that are not in the production database. From 2026-12-03 on, the ledger's `provider_cost` per day matches `GET /v1/usage` to the nanodollar (2026-12-03: 7 generations, $0.605582500, checked before the webhook tests that followed).

## After deploying

Run the manual checks in [docs/MANUAL_TESTS.md](docs/MANUAL_TESTS.md) against production and reconcile the costs with Pixelforge.
