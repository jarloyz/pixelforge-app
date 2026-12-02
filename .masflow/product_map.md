# Product Map

> **What the product does, for whom, and where it lives.** One entry per capability, grouped by product area.
> Built by `/masflow map` (researcher `survey` → documenter `map`) and kept current by the documenter in Phase 6.
> Every story is linked to a capability ID (`capability:` in the handoff front matter).
> Status: `live` · `beta` · `building` · `planned` · `deprecated`
> Paths are relative to `/home/jarloyz/estudio/pixelforge-app/web` (W) unless they start with `docs/` or `DECISIONS.md`. Doc refs: P = docs/PLAN.md, A = docs/ARCHITECTURE.md, S = docs/SPEC.md, D = DECISIONS.md, C = .masflow/core_architecture.md (line numbers as of 2026-12-01).
> Mapped 2026-12-01 from two surveys (starter kit code, planned product). HU1 (CAP-PROVIDER-01) is the first Pixelforge-specific capability implemented.

## Areas
| Area | Purpose | Capabilities |
|---|---|---|
| AUTH | Account access (Laravel Fortify, starter kit) | CAP-AUTH-01, CAP-AUTH-02, CAP-AUTH-03 |
| SHELL | Landing and dashboard shell | CAP-SHELL-01 |
| ACCT | User account settings (starter kit) | CAP-ACCT-01, CAP-ACCT-02, CAP-ACCT-03 |
| PROVIDER | Integration with the Pixelforge API | CAP-PROVIDER-01 |
| BILLING | Money, pricing, ledger, credits | CAP-BILLING-01, CAP-BILLING-02 |
| GEN | Image generation lifecycle: create, webhook, history | CAP-GEN-01, CAP-GEN-02, CAP-GEN-03 |
| OPS | Deploy and processes | CAP-OPS-01 |
| ADMIN | Admin reporting | CAP-ADMIN-01 |

## AUTH

### CAP-AUTH-01 — Registration
- **Area:** AUTH · **Status:** live · **Project(s):** pixelforge
- **User value:** a visitor creates an account.
- **Entry points:** Fortify registration route; `Features::registration()` config/fortify.php:146; view `auth/Register` FortifyServiceProvider.php:66-68.
- **Components:** CreateNewUser, FortifyServiceProvider, page `resources/js/pages/auth/Register.vue`.
- **Data & integrations:** `users` table.
- **Stories:** starter kit (D #0) · **Docs/plans:** tests `tests/Feature/Auth/RegistrationTest.php`.
- **Gaps & risks:** none.

### CAP-AUTH-02 — Login and logout
- **Area:** AUTH · **Status:** live · **Project(s):** pixelforge
- **User value:** a user signs in and out.
- **Entry points:** Fortify login/logout routes; view `auth/Login` FortifyServiceProvider.php:51-54; rate limiter `login` 5/min per email+IP :78-82.
- **Components:** FortifyServiceProvider, page `resources/js/pages/auth/Login.vue`.
- **Data & integrations:** `users`, `sessions` tables.
- **Stories:** starter kit (D #0) · **Docs/plans:** tests `tests/Feature/Auth/AuthenticationTest.php`.
- **Gaps & risks:** two-factor is NOT enabled (config/fortify.php:145-148) though `app/Models/User.php:19-21,27` references two_factor fields with no migration; see board.

### CAP-AUTH-03 — Password reset
- **Area:** AUTH · **Status:** live · **Project(s):** pixelforge
- **User value:** a user recovers access by email.
- **Entry points:** Fortify forgot/reset routes; `Features::resetPasswords()` config/fortify.php:147; views FortifyServiceProvider.php:56-64.
- **Components:** ResetUserPassword, pages `resources/js/pages/auth/ForgotPassword.vue`, `resources/js/pages/auth/ResetPassword.vue`.
- **Data & integrations:** `password_reset_tokens` (migration 0001_01_01_000000), mail config.
- **Stories:** starter kit (D #0) · **Docs/plans:** tests `tests/Feature/Auth/PasswordResetTest.php`.
- **Gaps & risks:** none.

## SHELL

### CAP-SHELL-01 — Landing and dashboard shell
- **Area:** SHELL · **Status:** live · **Project(s):** pixelforge
- **User value:** the entry pages; the dashboard is a placeholder to be replaced by the Pixelforge pages.
- **Entry points:** `/` (Inertia Welcome) routes/web.php:5; `dashboard` behind `auth`+`verified` routes/web.php:7-9.
- **Components:** pages `Welcome.vue`, `Dashboard.vue`; layouts `resources/js/layouts`; AppShell, AppSidebar, AppHeader, NavMain, NavUser.
- **Data & integrations:** none.
- **Stories:** starter kit · **Docs/plans:** tests `tests/Feature/DashboardTest.php`, `tests/Feature/ExampleTest.php`.
- **Gaps & risks:** `verified` middleware is applied but email verification is not enabled (User does not implement MustVerifyEmail); see board.

## ACCT

### CAP-ACCT-01 — Profile edit, update and delete
- **Area:** ACCT · **Status:** live · **Project(s):** pixelforge
- **User value:** a user manages their profile and can delete the account.
- **Entry points:** routes/settings.php:10-11,15; ProfileController edit/update/destroy (:20, :31, :49).
- **Components:** ProfileController, ProfileUpdateRequest, ProfileDeleteRequest, ProfileValidationRules, page `resources/js/pages/settings/Profile.vue`.
- **Data & integrations:** `users`.
- **Stories:** starter kit · **Docs/plans:** tests `tests/Feature/Settings/ProfileUpdateTest.php`.
- **Gaps & risks:** none.

### CAP-ACCT-02 — Password change
- **Area:** ACCT · **Status:** live · **Project(s):** pixelforge
- **User value:** a user changes their password.
- **Entry points:** `PUT settings/password` throttle 6/min routes/settings.php:20-22; security page :17-18.
- **Components:** SecurityController (edit :18-25, update :30-39), PasswordUpdateRequest, PasswordValidationRules, page `resources/js/pages/settings/Security.vue`.
- **Data & integrations:** `users`.
- **Stories:** starter kit · **Docs/plans:** tests `tests/Feature/Settings/SecurityTest.php`.
- **Gaps & risks:** SecurityController::edit injects TwoFactorAuthenticationRequest while two-factor is disabled.

### CAP-ACCT-03 — Appearance
- **Area:** ACCT · **Status:** live · **Project(s):** pixelforge
- **User value:** a user picks light/dark/system theme (client-side).
- **Entry points:** routes/settings.php:24; page `resources/js/pages/settings/Appearance.vue`.
- **Components:** HandleAppearance middleware, composable `useAppearance.ts`, `AppearanceTabs.vue`.
- **Data & integrations:** none.
- **Stories:** starter kit · **Docs/plans:** none.
- **Gaps & risks:** no test.

## PROVIDER

### CAP-PROVIDER-01 — Pixelforge config and client
- **Area:** PROVIDER · **Status:** live (HU1; `ImageProvider` interface still planned for HU3) · **Project(s):** pixelforge
- **User value:** the app talks to Pixelforge with typed errors (RateLimited with retryAfter, ConcurrencyLimited, Overloaded, Validation, ContentPolicy, DailyLimit) so callers can react per case.
- **Entry points:** none public (no route, no container binding); config key `services.pixelforge` (key, webhook_secret, base_url) in `config/services.php`; `PixelforgeClient::createGeneration` and `::getGeneration` in `app/Infrastructure/Pixelforge/PixelforgeClient.php`.
- **Components:** PixelforgeClient; `app/Infrastructure/Pixelforge/Exceptions/` PixelforgeError (base) and RateLimited, ConcurrencyLimited, Overloaded, DailyLimit, ContentPolicy, Validation. Tests in `tests/Feature/Pixelforge` and `tests/Unit/Pixelforge`. Planned: ImageProvider interface (HU3), webhook signature verifier (HU4).
- **Data & integrations:** Pixelforge API (S:54-55 auth and error table, S:65 limits and idempotency); keys only in `.env` (`PIXELFORGE_API_KEY`, `PIXELFORGE_WEBHOOK_SECRET`, `PIXELFORGE_BASE_URL`); tests use `Http::fake()`.
- **Stories:** HU1 · **Docs/plans:** P:65-72, A:39-41, A:107-110, C:8; D #19-#34.
- **Gaps & risks:** PixelforgeError traces can carry `send()` args (prompt, metadata, idempotency key): HU3 logging decision; `Validation` param/errors and providerCode unredacted and unbounded; `base_url` not scheme-checked; redaction exact-match only; response size unbounded, huge `Retry-After` not capped (HU3 job caps its wait); `Http::preventStrayRequests()` only in the client test; no `test_groups` for this capability yet. See board Inbox.

## BILLING

### CAP-BILLING-01 — Money and pricing
- **Area:** BILLING · **Status:** live (estimate and markup; actual cost not yet used, HU4 charges) · **Project(s):** pixelforge
- **User value:** the user is charged provider cost + 25%, rounded up, in integer nanodollars; estimates are min/max.
- **Entry points:** none public; `PricingService::estimate|actual` and `Markup` used by RequestGeneration and the estimate endpoint (`generations.estimate`).
- **Components:** Money, Markup (`app/Domain/Money`), PricingService (`app/Domain/Pricing`), GetPricing (`app/Application`, 5 min cache of `/v1/pricing`). Tests `tests/Unit/Domain`.
- **Data & integrations:** `GET /v1/pricing` (S:135-172) via `ImageProvider::getPricing`; `ledger_entries` (A:54) still planned.
- **Stories:** HU2 · **Docs/plans:** P:69-72, P:24-41, A:31-33, A:89-92, D #1-3, #17-18, #35-#51.
- **Gaps & risks:** rates with more than 3 decimals throw (D #35, pending Human); pricing unreachable refuses the submit.

### CAP-BILLING-02 — Credits and balances (bonus)
- **Area:** BILLING · **Status:** planned · **Project(s):** pixelforge
- **User value:** a user buys fake credits; the max estimate is held, released, and generation is blocked if unaffordable.
- **Entry points:** planned page Credits (A:43).
- **Components:** planned balance derived from ledger (A:57).
- **Data & integrations:** `ledger_entries` types credit_purchase, hold, hold_release (A:54).
- **Stories:** HU8 (bonus, only after HU1-HU6) · **Docs/plans:** P:90-94, A:54, A:57, S:27.
- **Gaps & risks:** no DECISIONS entry; hold uniqueness and balance derivation unspecified.

## GEN

### CAP-GEN-01 — Create generation
- **Area:** GEN · **Status:** live (HU3; page not yet checked in a browser by the Human) · **Project(s):** pixelforge
- **User value:** a user submits prompt, size, quality and up to 4 reference URLs and sees a server-computed live estimate.
- **Entry points:** routes `generate` (page), `generations.estimate`, `generations.store` (throttled, auth) via `GenerationController`; `resources/js/pages/Generate.vue`; queued job `SubmitGeneration`.
- **Components:** GenerationController, RequestGeneration, SubmitGeneration, GetPricing, ImageProvider (`app/Application`), GenerationStatus, GenerationOptions (`app/Domain/Generation`), Generation model (`app/Infrastructure/Persistence`). Tests `tests/Feature/Generation`, `tests/Unit/Domain`.
- **Data & integrations:** `generations` (local UUID = Idempotency-Key = metadata.local_id); `POST /v1/generations` (S:65-96).
- **Stories:** HU3 · **Docs/plans:** P:73-75, A:71-77, A:83-84, D #3,#4,#8,#14,#15,#17, #35-#51.
- **Gaps & risks:** Retry-After 1 h bound pending Human (D #43); no frontend test; no global or daily spend cap across users; no `test_groups` configured yet; webhook and charge are HU4.

### CAP-GEN-02 — Webhook ingestion and charging
- **Area:** GEN · **Status:** live (HU4) · **Project(s):** pixelforge
- **User value:** the generation reaches its final state and is charged exactly once.
- **Entry points:** `POST /webhooks/pixelforge` (outside the web group, no CSRF) via PixelforgeWebhookController.
- **Components:** WebhookSignature (`app/Infrastructure/Pixelforge`), PixelforgeWebhookController, ApplyProviderUpdate (`app/Application`), WebhookEvent and LedgerEntry models (`app/Infrastructure/Persistence`). Tests `tests/Feature/Webhook`, `tests/Feature/Billing`.
- **Data & integrations:** `webhook_events` inbox (unique event_id), `ledger_entries` (unique per generation), `generations` result columns; webhooks S:207-248.
- **Stories:** HU4 · **Docs/plans:** P:76-79, A:59-67, A:78-81, D #5-7, #16, #52-#64, S:207-248.
- **Gaps & risks:** webhook throttle (D #52) pending Human before deploy; D #58, #59, #61-#64 pending Human; `webhook_events.payload`, jobs and failed_jobs keep prompts and signed image URLs with no retention policy (board RETENTION).

### CAP-GEN-03 — History and live status
- **Area:** GEN · **Status:** live (HU5; 3 s polling not yet checked by the Human) · **Project(s):** pixelforge
- **User value:** a user sees every generation with status, estimate, actual cost, image and error, updated live.
- **Entry points:** `GET history` (`generations.index`, GenerationController::index) with 3 s Inertia polling; `generations:poll-stuck` scheduled every minute (`routes/console.php`).
- **Components:** `resources/js/pages/History.vue`, PollStuckGenerations, PollStuckGenerationsCommand. Tests `tests/Feature/History`, `tests/Feature/Generation/PollStuckGenerationsTest.php`.
- **Data & integrations:** `generations` (`next_submit_at`, result columns); `GET /v1/generations/{id}` via ImageProvider.
- **Stories:** HU5 · **Docs/plans:** P:80-82, P:58, A:82-85, D #9, #10, #12, #52-#64.
- **Gaps & risks:** no frontend test; stuck threshold 2 min and UI poll 3 s recorded in DECISIONS, pending Human confirmation of some rows (#58-#64).

## OPS

### CAP-OPS-01 — Isolated public deploy
- **Area:** OPS · **Status:** ready to deploy (repo-side prep merged; not yet deployed) · **Project(s):** pixelforge
- **User value:** the reviewer can use the app online with ~10 varied generations already present.
- **Entry points:** `README.md` (deploy steps), `docs/MANUAL_TESTS.md`, `deploy/` (supervisor and cron examples), `.github/workflows/tests.yml` (CI at repo root); processes `queue:work` and `schedule:run` (A:113, C:9).
- **Components:** `deploy/` examples, root CI on PostgreSQL 18 and PHP 8.5; W/compose.yaml has only `laravel.test` and `pgsql` (dev).
- **Data & integrations:** production host chosen by the Human; DECISIONS #65-#71.
- **Stories:** HU6 (required) · **Docs/plans:** P:83-88, A:111-114, C:12, S:31-33.
- **Gaps & risks:** deploy, ~10 production generations and reconciliation are a Human task; CI green run pending first push; `web/.github/dependabot.yml` not read by GitHub; compose lacks worker and scheduler (dev, MAP-2).

## ADMIN

### CAP-ADMIN-01 — Admin spend report (bonus)
- **Area:** ADMIN · **Status:** planned · **Project(s):** pixelforge
- **User value:** an admin sees spend per UTC day and user, compared with Pixelforge `/v1/usage`.
- **Entry points:** planned page Admin/Report (A:43).
- **Components:** planned ReconcileUsage (A:38).
- **Data & integrations:** `ledger_entries`, `GET /v1/usage` (S:173-206).
- **Stories:** HU7 (bonus, only after HU1-HU6) · **Docs/plans:** P:89, A:38, S:26.
- **Gaps & risks:** how an admin is identified is unspecified; no DECISIONS entry.
