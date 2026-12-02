---
masflow: 1
story: HU2-HU3
title: "Money, pricing and create generation"
capability: CAP-BILLING-01
track: full
phase: 6
status: complete
current_slice: null
next_agent: documenter
next_task: Phase 6 (light) for HU2-HU3
updated_by: masflow
updated_at: 2026-12-01
---
# MAS-Flow Handoff

> Single source of truth for the CURRENT story. The front matter and the Execution Log are written only by the orchestrator, through `masflow.py log`.
> Keep it small (`masflow.py check` enforces the budgets): slice specs live in `slices/slice-<id>.md`, detail lives in the agents' results.
> `masflow.py archive-story` moves this file and `slices/` to `archive/<story>/` and resets it to this template.

## 1. User Story
_Light process: written by `architect` (no planner). Sources: PLAN.md §2 and §4 HU2-HU3, ARCHITECTURE.md "Flows" 1-2 and 5, SPEC.md "Pricing and token usage"._

**As a** signed-in user **I want** to write a prompt, pick size, quality and up to 4 reference URLs, see what it will cost before I submit, and have the request reach Pixelforge reliably **so that** I know the price range and never get a duplicate or a silent failure.

**In scope:** Domain money and pricing (HU2); `generations` table; request + queued submit; estimate endpoint; Generate page (HU3). **Out of scope:** webhook, ledger and charging (HU4), history page, UI polling, stuck-generation poller (HU5), deploy.

### Acceptance criteria
- **AC1 Money.** Given an amount in nanodollars, when it is added, multiplied by a token count or printed, then only integers are used and it prints as a 9-decimal string (`373875000` is `0.373875000`).
- **AC2 Markup.** Given a cost, when the 25% markup is applied, then the result is `ceil(cost × 5 / 4)` nanodollars (1 gives 2, 4 gives 5, 373875000 gives 467343750).
- **AC3 Estimate smoke.** Given the docs' pricing, `high`, `1536x1024`, a 400-character prompt and 2 reference images, then cost is `0.286225000` to `0.373875000` and the user price is `0.357781250` to `0.467343750`.
- **AC4 Text tokens.** Given n = `ceil(chars / 4)` counted with `mb_strlen`, then min = `ceil(n × 0.85)` and max = `floor(n × 1.15)` in integer arithmetic (7 gives 6 to 8; four emoji are 1 token).
- **AC5 Actual cost.** Given the usage and rates of the docs' succeeded example (12 / 765 / 6450 / 3184), then the cost is `0.305510000`; a rate that cannot be an exact number of nanodollars per token is rejected, never rounded.
- **AC6 Status order.** `queued`(0) < `processing`(1) < `succeeded` | `failed`(2): a status only moves to a higher rank, and a final status never changes.
- **AC7 Request.** Given a signed-in user and valid input, when they submit, then exactly one `generations` row exists (theirs, `queued`, UUID id, estimate min and max stored) and one `SubmitGeneration` job is dispatched. A guest is redirected to login. Invalid input (empty or over 4,000 characters, unknown size or quality, 5 URLs, a non-http(s) URL) creates no row and no job and shows the errors.
- **AC8 Submit.** When the job runs, then the POST carries `Idempotency-Key` = the local UUID and `metadata.local_id` = the same UUID, and the row stores the provider `gen_` id and `rates`.
- **AC9 Overload and rate limit.** Given a 503 `overloaded` or a 429 `rate_limit_exceeded`, then the job retries with the same key and the same body, after waiting at least `Retry-After` and a growing backoff; after 5 attempts the row is `failed` with a readable message.
- **AC10 Concurrency limit.** Given a 429 `concurrency_limit_exceeded`, then the job is queued again without spending an attempt; after about 10 minutes the row is `failed` with a readable message.
- **AC11 Rejections.** Given `daily_limit_exceeded`, `content_policy_violation`, `validation_failed` or another non-retryable answer, then the row is `failed` with a readable message and nothing is retried.
- **AC12 Safe job.** The job never changes a final row, never submits a row that already has a provider id, and logs neither the prompt nor an exception object.
- **AC13 Live estimate.** Given the Generate page, when the form changes, then the page shows "between $X and $Y" from the server estimate endpoint (auth only). `/v1/pricing` is fetched at most once per 5 minutes. When pricing is unavailable the user gets a readable error and nothing is created.
- **AC14 Test guard.** Any test that sends an HTTP request without a fake fails, and tests run with fake `PIXELFORGE_*` values.

## 2. Research Pointers
_Persisted by the orchestrator from `researcher` results (Phase 2): path, lines, one-line why._

## 3. Technical Plan
**Approach:** Domain stays pure (core_architecture §3, §4.1, §4.8): `Money`, `Markup`, `PricingService` and `GenerationStatus` have no Laravel imports and are unit-tested. `ImageProvider` lives in `app/Application` because Application is its only consumer and ARCHITECTURE.md:46 says Infrastructure implements Domain/Application interfaces (the Domain never calls a provider); `PixelforgeClient` implements it and gains `getPricing()`. `SubmitGeneration` keeps its own `attempt` counter and re-dispatches itself with a delay instead of `release()`, so a concurrency wait cannot spend an attempt (#14) and the retry rule is readable in one method. `rates` on the row come from the provider's 202 answer (§4.5), the estimate from cached `/v1/pricing`. Slices run one at a time.

### Slices
| # | Title | Project | Layer | Executor | Depends on | Wave | Risk | AC | Status | Branch | Retries |
|---|---|---|---|---|---|---|---|---|---|---|---|
| 1 | Test guard, decisions, Money, Markup, PricingService | pixelforge | Domain + test setup | executor_laravel | — | 1 | high | AC1-5, AC14 | closed | masflow/HU2-HU3 | 0 |
| 2 | GenerationStatus, options, `generations` table and model | pixelforge | Domain + Persistence | executor_laravel | 1 | 2 | low | AC6 | closed | masflow/HU2-HU3 | 0 |
| 3 | ImageProvider, `getPricing()`, SubmitGeneration job | pixelforge | Application + Infrastructure | executor_laravel | 2 | 3 | high | AC8-12 | closed | masflow/HU2-HU3 | 0 |
| 4 | RequestGeneration, estimate endpoint, Generate page | pixelforge | Application + Http + UI | executor_laravel | 1, 2, 3 | 4 | high | AC7, AC13 | closed | masflow/HU2-HU3 | 0 |
| fix-1 | Story-close fixes: Retry-After always respected, 1 s floor, submit throttle 10/min, DECISIONS markers | pixelforge | Application + Http | executor_laravel | 4 | 5 | high | AC9, AC10, AC7 | closed | masflow/HU2-HU3 | 0 |
| fix-2 | Security re-audit: separate throttle counters, bound absurd Retry-After at 1 h (pending Human) | pixelforge | Application + Http | executor_laravel | fix-1 | 6 | high | AC7, AC9, AC10 | closed | masflow/HU2-HU3 | 0 |

Slices 1 and 4 exceed the usual file cap (Human: big slices); the extra files are doc, config, fixture and route edits.

### AC Traceability
| AC | Slice | Test(s) |
|---|---|---|
| AC1 | 1 | `MoneyTest::test_prints_nine_decimals`, `::test_plus_and_times_use_integers` |
| AC2 | 1 | `MoneyTest::test_markup_rounds_up_to_the_nanodollar` |
| AC3 | 1 | `PricingServiceTest::test_estimate_matches_the_docs_worked_example` |
| AC4 | 1 | `PricingServiceTest::test_text_token_bounds_round_inward`, `::test_prompt_length_counts_unicode_characters` |
| AC5 | 1 | `PricingServiceTest::test_actual_matches_the_docs_succeeded_example`, `::test_rate_with_more_than_three_decimals_is_rejected` |
| AC6 | 2 | `GenerationStatusTest::test_only_moves_to_a_higher_rank` |
| AC7 | 4 | `GenerateTest::test_store_creates_a_queued_generation_and_dispatches_submit`, `::test_store_rejects_invalid_input_and_creates_nothing`, `::test_guest_is_redirected` |
| AC8 | 3 | `SubmitGenerationTest::test_sends_idempotency_key_and_local_id_and_stores_provider_id_and_rates` |
| AC9 | 3 | `::test_503_then_success_uses_the_same_key_and_body`, `::test_retry_waits_for_retry_after_or_backoff`, `::test_fails_readably_after_5_attempts` |
| AC10 | 3 | `::test_concurrency_limit_requeues_without_spending_an_attempt`, `::test_concurrency_limit_fails_after_10_minutes` |
| AC11 | 3 | `::test_non_retryable_errors_fail_the_generation` |
| AC12 | 3 | `::test_does_nothing_when_final_or_already_submitted`, `::test_logs_no_prompt_and_no_exception` |
| AC13 | 3, 4 | `PixelforgePricingTest::test_get_pricing_sends_no_authorization_header`, `GenerateTest::test_estimate_returns_the_docs_range`, `::test_pricing_is_fetched_once_in_5_minutes`, `::test_pricing_unavailable_gives_a_readable_error` |
| AC14 | 1 | `StrayRequestGuardTest::test_unfaked_request_fails` |

### Pending Human confirmation (simplest option taken; recorded in DECISIONS by slice 1)
1. A rate with more than 3 non-zero decimals throws instead of rounding.
2. Retry wait = `max(Retry-After, 2^attempt s)`, capped at 120 s.
3. Retry mechanism: the job re-dispatches itself with its own attempt counter (`$tries = 1`), not `release()`.
4. Pricing unavailable: no estimate, the submit is refused with a readable error, no row.
5. Money is shown as the exact 9-decimal string; a shorter display format is left to HU5.
6. `text_token_variance` (a JSON number) becomes an integer percent once; it is the only float read, never money.
7. Deleting a user cascades to their generations (HU4 must decide what the ledger keeps).
8. Plain `PixelforgeError`: no status or 5xx is retried like 503; any other status fails at once.

### Human tasks
- R4: before story close, add `test_groups` in `masflow.config.json`: CAP-BILLING-01 = `tests/Unit/Domain`; CAP-GEN-01 = `tests/Feature/Generation`.

### Risks & Rollback
- The global stray-request guard or the forced `PIXELFORGE_*` values break an HU1 or starter test → slice 1 runs `tests/Feature/Pixelforge`, `tests/Unit/Pixelforge` and `tests/Feature/Auth` and fixes the test setup only.
- Application imports the typed exceptions from Infrastructure → accepted and recorded; moving them is a rename-only change.
- `QUEUE_CONNECTION=sync` in tests runs a dispatched job inline → slice 4 tests use `Queue::fake()`.
- Rollback: the story is additive (one new table, new classes, new routes); drop the branch.

## 4. Execution Log
_Append-only, one short line per result, written by `masflow.py log`: `- <date> <agent[:mode]> <status> — <summary>`._
- 2026-12-01 human success — Story A = HU2+HU3 started (branch masflow/HU2-HU3); light process: no planner/plan reviews, short architect plan, big slices, commits without per-slice ask, gates only before merge; deadline 4h total
- 2026-12-01 architect warnings — architect: §1 (AC1-14) + §3 + 4 slice specs for HU2-HU3; risk high on 1,3,4; 9 choices pending Human confirmation (DECISIONS #35,#43-#50)
- 2026-12-01 architect success — slice 1: architect: slice-1 and slice-4 specs trimmed by wording; masflow check OK
- 2026-12-01 executor_laravel warnings — slice 1: 10 files, 15 tests, suites+pint+phpstan green; deviations: no separate red run (TDD), 1 extra test, extra input validation
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice 1: commit 7481fa9 (10 files)
- 2026-12-01 masflow:checks success — slice 1: pixelforge: 1 slice checks passed
- 2026-12-01 masflow success — slice 1 closed (7481fa9, checks green; light process: no per-slice code_audit, guard reads it at story close)
- 2026-12-01 executor_laravel success — slice 2: 7 files created, 4 test methods (19 cases), red run seen then green, Pint and PHPStan clean; no deviations
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice 2: commit f3088b7 (7 files)
- 2026-12-01 masflow:checks success — slice 2: pixelforge: 1 slice checks passed
- 2026-12-01 masflow success — slice 2 closed (f3088b7, checks green)
- 2026-12-01 executor_laravel success — slice 3: 6 files + 1 extra (Generation @property docblocks), 25 tests, 188 green, Pint+PHPStan7 clean; send()/newRequest() gained $authenticated flag for getPricing
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice 3: commit 73906ff (7 files)
- 2026-12-01 masflow:checks success — slice 3: pixelforge: 1 slice checks passed
- 2026-12-01 masflow success — slice 3 closed (73906ff, checks green; extra file = Generation docblocks only, guard reads at story close per light process)
- 2026-12-01 executor_laravel success — slice 4: 7 files, 11 test methods (24 cases), 215 green, Pint+PHPStan7+build+types+vp check clean; native select/inputs, useHttp for estimate; page not checked in a browser
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice 4: commit 1daadd1 (7 files)
- 2026-12-01 masflow:checks success — slice 4: pixelforge: 1 slice checks passed
- 2026-12-01 masflow success — slice 4 closed (1daadd1, checks green); story close gates next: security + guard story_audit + tester
- 2026-12-01 tester success — story A close: 238/240 PHP passed (0 failed, 2 pre-existing Fortify skips), types+lint clean, AC1-14 mapped to passing tests, no acceptance configured
- 2026-12-01 guard:story_audit warnings — guard story_audit HU2-HU3: money maths and retry rules correct, AC1-12+AC14 proven, AC13 weak (UI untested); warnings: Retry-After capped at 120s vs AC9 (pending #43), no frontend test
- 2026-12-01 security:story_audit warnings — security story_audit HU2-HU3: 0 critical; W1 no throttle on POST /generations (Human decision), W2 concurrency Retry-After 0 hot loop; audits and secrets grep clean, deps unchanged
- 2026-12-01 human success — slice fix-1: Human: respect Retry-After always (cap only own backoff); confirm pending #35,#44-#50; throttle POST /generations 10/min/user; will test /generate page by hand; then went to sleep: finish everythin…
- 2026-12-01 executor_laravel success — slice fix-1: 5 files, 3 tests written/updated, 201 green, pint+phpstan clean; own-backoff 120s cap unreachable with 5 attempts, no test case for it
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice fix-1: commit 1aa1d80 (5 files)
- 2026-12-01 masflow:checks success — slice fix-1: pixelforge: 1 slice checks passed
- 2026-12-01 masflow success — slice fix-1: fix-1 closed (1aa1d80, checks green); re-audit guard+security scoped to 1daadd1..1aa1d80 + tester
- 2026-12-01 guard:story_audit success — guard re-audit fix-1: Retry-After cap finding resolved (AC9 satisfied), throttle + DECISIONS #43/#51 ok; info: own-backoff cap unreachable, no test
- 2026-12-01 tester success — HU2-HU3 re-run after fix-1: 242 tests, 240 passed, 0 failed, 2 pre-existing skips (AC mapping from first close run still valid)
- 2026-12-01 security:story_audit warnings — slice fix-2: security re-audit fix-1: W1+W2 closed; new N1 store throttle shares counter with estimate (bug), N2 huge Retry-After overflow -> fix-2 (1h bound chosen by orchestrator, pending Huma…
- 2026-12-01 executor_laravel success — slice fix-2: 5 files, 3 tests added (throttle separation, Retry-After 1h bound on both paths), 208 green, pint+phpstan clean
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice fix-2: commit 77cc4e9 (5 files)
- 2026-12-01 masflow:checks success — slice fix-2: pixelforge: 1 slice checks passed
- 2026-12-01 masflow success — slice fix-2: fix-2 closed (77cc4e9, checks green, executor ran 208 tests green); security re-audit scoped to 1aa1d80..77cc4e9
- 2026-12-01 security:story_audit success — security re-audit fix-2: N1 and N2 closed, no new findings above info; 1h Retry-After bound safe, pending Human confirmation
- 2026-12-01 masflow needs_human — story A gates all green (guard, security, tester after fix-1/fix-2); merge-story denied again by the permission system; Human merges masflow/HU2-HU3 into main
- 2026-12-01 human success — Human asked the orchestrator to commit and merge; story A merged into main as 234bc80 (no push)
- 2026-12-01 documenter success — phase 6: HU2-HU3 consolidated; 6 state files updated, 9 components registered, R5-R6 added, 3 Inbox cards
- 2026-12-01 masflow:archive_story success — story HU2-HU3 archived

## 5. Open Issues
_Unresolved findings (one line each: gate, severity, file:line, required action) and questions for the Human._
