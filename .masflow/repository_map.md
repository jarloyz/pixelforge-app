# Repository Map (Maintained by the Documenter)

> Organized **by project and area/bounded context** (never by story): one section per area with its directories and their responsibility. Stories go to history.md.
> **Researcher:** read this map first to know where to look before opening files.
> Paths relative to the project root `/home/jarloyz/estudio/pixelforge-app/web` unless stated. Planned directories (from docs/ARCHITECTURE.md:28-44) are marked *planned* and do not exist yet.

## workspace — docs and state
- `docs/` (repo root) — SPEC.md (assessment + Pixelforge API), ARCHITECTURE.md (layers, data, transition rule, tests), PLAN.md (money maths, HU1-HU8; Spanish).
- `DECISIONS.md` (repo root) — numbered choices; updated in the same slice as the choice.
- `README.md` (repo root) — project overview, local run and deploy steps.
- `docs/MANUAL_TESTS.md` — manual production test table.
- `deploy/` (repo root) — supervisor and cron examples for the queue worker and scheduler.
- `.github/workflows/` (repo root) — CI (`tests.yml`, PostgreSQL 18, PHP 8.5, `working-directory: web`).
- `.masflow/` (repo root) — pipeline state; `MAS-Flow/` — methodology.

## pixelforge — tooling and environment
- `compose.yaml` — Sail services `laravel.test` (PHP 8.5) and `pgsql` (postgres:18-alpine); no queue worker or scheduler service.
- `composer.json`, `package.json`, `vite.config.ts`, `pint.json`, `phpunit.xml` — build, lint and test config; `composer test` runs pint, phpstan, artisan test.
- CI lives at the repo root (`.github/workflows/`), not under `web/`.
- `bootstrap/app.php` — registers web routes, console and `/up`; middleware stack.
- `config/` — app, auth, cache, database, filesystems, fortify, inertia, logging, mail, queue, services (with `pixelforge` key), session.

## pixelforge — Auth (CAP-AUTH-*)
- `app/Actions/Fortify/` — CreateNewUser, ResetUserPassword.
- `app/Providers/FortifyServiceProvider.php` — binds actions, views, login rate limiter.
- `app/Concerns/PasswordValidationRules.php` — shared password rules.
- `resources/js/pages/auth/` — Login, Register, ForgotPassword, ResetPassword.
- `resources/js/layouts/auth/`, `AuthLayout` — auth page layouts.
- `tests/Feature/Auth/` — registration, authentication, password reset tests.

## pixelforge — Account settings (CAP-ACCT-*)
- `routes/settings.php` — 7 settings routes.
- `app/Http/Controllers/Settings/` — ProfileController, SecurityController.
- `app/Http/Requests/Settings/` — form requests; `app/Concerns/ProfileValidationRules.php`.
- `app/Http/Middleware/HandleAppearance.php` — theme cookie/share.
- `resources/js/pages/settings/` — Profile, Security, Appearance; `resources/js/layouts/settings/Layout.vue`.
- `tests/Feature/Settings/` — profile and security tests.

## pixelforge — App shell and frontend base (CAP-SHELL-01)
- `routes/web.php` — `/` and `dashboard`.
- `resources/js/pages/` (lowercase) — Inertia pages; Pixelforge pages (Generate, History, Credits, Admin/Report) *planned* here.
- `resources/js/components/` — AppShell, AppSidebar, AppHeader, NavMain, NavUser, Breadcrumbs, Heading, InputError, TextLink, AppearanceTabs; `components/ui/` primitives (reka-ui).
- `resources/js/composables/`, `resources/js/lib/` — useInitials, useCurrentUrl, useAppearance; utils, flashToast.
- `resources/js/routes/`, `resources/js/actions/` — generated Wayfinder output.
- `resources/js/app.ts`, `resources/views/app.blade.php`, `resources/css/app.css` — entry files.
- `app/Http/Middleware/HandleInertiaRequests.php` — shared Inertia props.
- `app/Http/Controllers/Controller.php` — base controller.

## pixelforge — Data (users)
- `app/Models/User.php`, `database/factories/UserFactory.php`, `database/seeders/DatabaseSeeder.php`.
- `database/migrations/` — users/password_reset_tokens/sessions, cache, jobs tables.

## pixelforge — Domain: Money, Pricing, Generation (CAP-BILLING-01, CAP-GEN-*)
- `app/Domain/Money/` — Money (integer nanodollars), Markup (25%, rounded up).
- `app/Domain/Pricing/` — PricingService (estimate, actual cost).
- `app/Domain/Generation/` — GenerationStatus (rank order), GenerationOptions (size, quality).

## pixelforge — Application: use cases (CAP-GEN-01; later CAP-GEN-02, CAP-ADMIN-01)
- `app/Application/` — ImageProvider (interface, lives here, not in Infrastructure), GetPricing, RequestGeneration, SubmitGeneration (job), ApplyProviderUpdate (transition and charge), PollStuckGenerations; *planned* ReconcileUsage (bonus).
- `app/Console/Commands/PollStuckGenerationsCommand.php` — `generations:poll-stuck`, scheduled every minute in `routes/console.php`.

## pixelforge — Http and UI: generation (CAP-GEN-01)
- `app/Http/Controllers/GenerationController.php` — Generate page, estimate, store and history index endpoints.
- `app/Http/Controllers/PixelforgeWebhookController.php` — `POST /webhooks/pixelforge` (CAP-GEN-02).
- `resources/js/pages/Generate.vue` — Generate page with live estimate.
- `resources/js/pages/History.vue` — History page with 3 s polling (CAP-GEN-03).

## pixelforge — Infrastructure: Pixelforge and persistence (CAP-PROVIDER-01; persistence planned)
- `app/Infrastructure/Pixelforge/` — PixelforgeClient (create, get generation and pricing over `Http::`; implements ImageProvider); `WebhookSignature.php` — HMAC verifier for webhooks.
- `app/Infrastructure/Pixelforge/Exceptions/` — PixelforgeError base and the typed errors RateLimited, ConcurrencyLimited, Overloaded, DailyLimit, ContentPolicy, Validation.
- `config/services.php` — `services.pixelforge` entry (key, webhook_secret, base_url).
- `app/Infrastructure/Persistence/` — Generation model (`database/factories/GenerationFactory.php`), WebhookEvent (inbox), LedgerEntry (charges).

## pixelforge — Tests
- `tests/Unit/`, `tests/Feature/`, `tests/TestCase.php` — PHPUnit 12 classes; run `./vendor/bin/sail test`. Tests never call Pixelforge (`Http::fake()`).
- `tests/Feature/Pixelforge/` — PixelforgeConfigTest (env and config), PixelforgeClientTest (client behaviour under `Http::fake()`).
- `tests/Unit/Pixelforge/` — RetryAfterErrorsTest, RequestErrorsTest (error classes as data carriers).
- `tests/Unit/Domain/` — MoneyTest, PricingServiceTest, GenerationStatusTest.
- `tests/Feature/Webhook/`, `tests/Feature/Billing/`, `tests/Feature/History/` — webhook, ApplyProviderUpdate and ledger schema, history page tests.
- `tests/Feature/Generation/` — GenerateTest, GenerationModelTest, SubmitGenerationTest, PollStuckGenerationsTest. `tests/TestCase.php` blocks stray HTTP requests globally.
