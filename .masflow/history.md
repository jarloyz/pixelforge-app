# User Story History

> Completed stories and ADRs, appended by the documenter in Phase 6. Read it for historical context; never rewrite past entries.

<!-- Entry template:
## HU-XXX — <title> (<date>)
- **Capability:** CAP-... · **Track / Option:** ... · **Slices:** N · **Projects:** ...
- **Outcome:** what now exists, in 2-4 lines
- **Decisions:** context → decision → consequence
- **Files:** created/modified (grouped by project)
- **Rejections:** count by agent (tester/guard) and main causes
-->

## HU1 — Pixelforge config and client (2026-12-01)
- **Capability:** CAP-PROVIDER-01 · **Track / Option:** full / A (minimal concrete client) · **Slices:** 6 + fix-1 · **Projects:** pixelforge
- **Outcome:** `services.pixelforge` (key, webhook_secret, base_url with the public default) and a concrete `PixelforgeClient` (`createGeneration`, `getGeneration`) that returns decoded arrays (rates stay decimal strings), never retries, uses fixed 5 s / 15 s timeouts, does not follow redirects and turns every failure into a `PixelforgeError` (six typed subclasses chosen by provider `code`). 124 tests green. Merged into main by the Human (merge commit 338755b; branch tip 73b68a5; nothing pushed).
- **Commits:** 429b2ec (slice 1), b058664 + 2e4ec3b (slice 2 and its fix), ffa6877 (3), ba40d57 (4), 5725cd6 (5), 58d00ca (6), 73b68a5 (fix-1: empty idempotency key guard, redundant catch removed, send() comment).
- **Decisions:** DECISIONS #19-#34: #19 PostgreSQL 18 for app and tests; endpoints covered (create, get); `ConcurrencyLimited` separate from `RateLimited`; `PixelforgeError` base, no classes for 401/404/409; array return; env names and `base_url` default; fixed timeouts, no client retry (retries belong to the job); `retryAfter` is `?int`, digits only; `Validation` exposes `param`/`errors` (null / [] when absent); 2xx body must be a JSON object; no `$previous` chained and the key is redacted from provider messages; redirects disabled; ids `''`, `.`, `..` rejected; unset key fails fast. Consequence: HU3's job owns retries, backoff and the cap on a huge `Retry-After`.
- **ADR (process, 2026-12-01):** context: ~3 hour deadline for the remaining stories. Decision (Human): from HU2 on a lighter process: no planner or plan reviews, short architect plan, bigger slices, commits without per-slice approval, guard + security only before each merge, full security review only for HU4 (webhook). Consequence: fewer gates per slice; the story-close gates and the Human's diff review (`git diff main...masflow/<story>`) carry the control.
- **Files (pixelforge):** created `app/Infrastructure/Pixelforge/PixelforgeClient.php`, `app/Infrastructure/Pixelforge/Exceptions/` (PixelforgeError, RateLimited, ConcurrencyLimited, Overloaded, DailyLimit, ContentPolicy, Validation), `tests/Feature/Pixelforge/{PixelforgeConfigTest,PixelforgeClientTest}.php`, `tests/Unit/Pixelforge/{RetryAfterErrorsTest,RequestErrorsTest}.php`; modified `config/services.php`, `.env.example`, `../DECISIONS.md` (#19-#34).
- **Rejections:** guard 1 (slice 2: three tests called `Http::fake()` twice, so the second scenario was never exercised; fixed with data providers, one fake per scenario). Tester 1 (AC16 has no PHPUnit test; accepted by the orchestrator as a document check per plan §3, proven by guard story_audit). Checks 0, security 0 blocking (plan stage: 1 threat-model rejection, 5 controls RC1-RC5 applied; guard plan_review rejected once, resolved).
- **Open at close:** guard info on DECISIONS wording (#22/#25 quotes, #31 terse, #30 vs #33); secrets grep false positive at `PixelforgeConfigTest.php:90`; `test_groups` not yet in masflow.config.json; CI has no pgsql service; stray-request guard only in the client test. All carried to Inbox cards.
- **SRP smells:** none.

## HU2-HU3 — Money, pricing and create generation, story A (2026-12-01)
- **Capability:** CAP-BILLING-01, CAP-GEN-01 · **Track / Option:** full, light process · **Slices:** 4 + fix-1 + fix-2 · **Projects:** pixelforge
- **Outcome:** integer-nanodollar `Money`/`Markup`/`PricingService` (estimate, actual, 25% markup rounded up); `GenerationStatus` ordering; `generations` table and model; `ImageProvider` interface with `PixelforgeClient::getPricing()`; `SubmitGeneration` job with its own attempt counter (retries, Retry-After, concurrency wait, readable failures); `GetPricing` (5 min cache), `RequestGeneration`, `GenerationController` (estimate and store, throttled) and the Generate page. Global stray-request guard and fake `PIXELFORGE_*` in tests. Merged into main by the Human (234bc80; branch commits 7481fa9, f3088b7, 73906ff, 1daadd1, 1aa1d80, 77cc4e9; nothing pushed). 208+ PHP tests green.
- **Slices:** 1 test guard + Money/Markup/PricingService; 2 status, options, table, model; 3 ImageProvider + job; 4 request, estimate endpoint, page. fix-1: Retry-After always respected (own backoff capped at 120 s), 1 s floor, POST throttle 10/min, DECISIONS markers (guard AC9 warning, security W1/W2). fix-2: separate throttle counters, absurd Retry-After bounded at 1 h (security N1/N2).
- **Decisions:** DECISIONS #35-#51 (integer rate maths and rejection of rates with more than 3 decimals; retry wait max(Retry-After, 2^attempt); job re-dispatches itself instead of `release()`; pricing unavailable refuses the submit; 9-decimal display; cascade delete; #43 Retry-After bound, #51 throttle). Consequence: HU4 must decide what the ledger keeps when a user is deleted.
- **Files (pixelforge):** created `app/Domain/{Money,Pricing,Generation}`, `app/Application/{ImageProvider,GetPricing,RequestGeneration,SubmitGeneration}.php`, `app/Infrastructure/Persistence/Generation.php`, `app/Http/Controllers/GenerationController.php`, `resources/js/pages/Generate.vue`, generations migration and factory, `tests/Unit/Domain`, `tests/Feature/Generation`; modified `PixelforgeClient`, `routes/web.php`, `tests/TestCase.php`, `phpunit.xml`, `../DECISIONS.md`.
- **Rejections:** guard 0 rejections, 2 warnings (Retry-After cap vs AC9, no frontend test; fixed fix-1); security 0 critical, 4 warnings (W1 no throttle, W2 hot loop, N1 shared counter, N2 overflow; fixed fix-1/fix-2); tester 0; checks 0. Slice 1 skipped its separate red test run (reported).
- **Pending Human:** DECISIONS #43 (1 h Retry-After bound); manual check of `/generate` in a browser.
- **SRP smells:** none.

## HU4-HU5 — Webhook, charging, history and polling, story B (2026-12-01)
- **Capability:** CAP-GEN-02, CAP-GEN-03 · **Track / Option:** full, light process · **Slices:** 5 + fix-1 + fix-2 · **Projects:** pixelforge
- **Outcome:** `POST /webhooks/pixelforge` verifies the HMAC, stores the event in the `webhook_events` inbox and answers 204; `ApplyProviderUpdate` applies the transition and the charge (`ledger_entries`) in one transaction, once per generation; `GET /history` page with 3 s polling; `generations:poll-stuck` every minute backstops stuck generations (`next_submit_at`). 348 tests pass, 2 pre-existing skips. Merged into main (a87d7a1; branch commits 13fa5f4, bf83b3b, 1ca5016, 7fe2ad6, 8b29023, a851883, 4d7091f; nothing pushed).
- **Slices:** 1 persistence (webhook_events, ledger_entries, result columns, DECISIONS #52-#64); 2 ApplyProviderUpdate; 3 webhook endpoint and misbehaviour tests; 4 History page; 5 stuck poller. fix-1 (security W1 second submit chain under queue backlog, W2 https-only image_url test, mismatch log, delivery-attempt bound, sign-before-decode test; `dueAt` in SubmitGeneration). fix-2 (guard: reword DECISIONS #62/#44; security: markFailed keeps an accepted submit).
- **Decisions:** DECISIONS #52-#64 (webhook throttle #52, ledger and result columns, poller threshold and cadence, #62 duplicate-submit guard). Consequence: final states never change and a charge is unique per generation.
- **Files (pixelforge):** created `app/Infrastructure/Pixelforge/WebhookSignature.php`, `app/Http/Controllers/PixelforgeWebhookController.php`, `app/Application/{ApplyProviderUpdate,PollStuckGenerations}.php`, `app/Console/Commands/PollStuckGenerationsCommand.php`, `app/Infrastructure/Persistence/{WebhookEvent,LedgerEntry}.php`, `resources/js/pages/History.vue`, migrations, `tests/Feature/{Webhook,Billing,History}`; modified `GenerationController` (index), `SubmitGeneration`, `Generation`, `routes/web.php`, `routes/console.php`, `../DECISIONS.md`.
- **Rejections:** checks 0; tester 0; guard 0 blocking (2 info, 1 DECISIONS wording warning); security 0 critical (2 warnings W1 W2 + 4 info, fixed in fix-1/fix-2). Orchestrator: a combined `log` call recorded only one slice (R7).
- **Pending Human:** #52 webhook throttle before deploy; #58, #59, #61, #62, #63, #64; manual check of /history 3 s polling.
- **SRP smells:** none.

## HU6 — Deploy preparation, story C (2026-12-01)
- **Capability:** CAP-OPS-01 · **Track / Option:** standard, light process · **Slices:** 3 + fix-1 · **Projects:** pixelforge
- **Outcome:** the repo is ready to deploy: README (deploy steps), `docs/MANUAL_TESTS.md`, `deploy/` examples (supervisor with 1 queue process, cron), `.env.example` comments, and CI moved to the repo root on PostgreSQL 18 and PHP 8.5. Docs and config only, no code. Merged into main (merge "Merge story C (HU6)"; branch commits ec92170, 7534c3b, a47d7df, e6dfe44; nothing pushed). The deploy itself, ~10 production generations and the reconciliation remain a Human task (AC9).
- **Decisions:** Human H1-H6 recorded as DECISIONS #65-#71: CI at root with `working-directory: web`; production logs `daily` at `warning`; webhook keeps no throttle (#52 confirmed); one supervisor queue process; open registration with one shared key and `MAIL_MAILER=log` accepted for the review period.
- **Files (pixelforge):** created `README.md`, `docs/MANUAL_TESTS.md`, `deploy/` examples, `.github/workflows/tests.yml` (root); deleted `web/.github/workflows/tests.yml`; modified `web/.env.example`, `DECISIONS.md`.
- **Rejections:** checks 0 (not configured for docs); guard 0 blocking (2 info); security 0 critical (W1 README named a non-existent Docker image, plus 4 info; fixed in fix-1: existing image, key read without shell history, .env chmod 600 and non-root, log mailer note, cite #66).
- **Pending Human:** deploy and manual tests; `web/.github/dependabot.yml` is not read by GitHub; publish hygiene before making the repo public.
- **SRP smells:** none.
