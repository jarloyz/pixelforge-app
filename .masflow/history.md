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
