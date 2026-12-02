---
masflow: 1
story: HU4-HU5
title: "Webhook, charging, history and polling"
capability: CAP-GEN-02
track: full
phase: 6
status: complete
current_slice: null
next_agent: documenter
next_task: Phase 6 (light) for HU4-HU5
updated_by: masflow
updated_at: 2026-12-01
---
# MAS-Flow Handoff

> Single source of truth for the CURRENT story. The front matter and the Execution Log are written only by the orchestrator, through `masflow.py log`.
> Keep it small (`masflow.py check` enforces the budgets): slice specs live in `slices/slice-<id>.md`, detail lives in the agents' results.
> `masflow.py archive-story` moves this file and `slices/` to `archive/<story>/` and resets it to this template.

## 1. User Story
_Written by `planner` (Phase 1.5)._

Story B = HU4+HU5 (light process, no planner; written by the architect). Full text with AC1-AC14: `/home/jarloyz/estudio/pixelforge-app/.masflow/slices/story.md`.

## 2. Research Pointers
_Persisted by the orchestrator from `researcher` results (Phase 2): path, lines, one-line why._

## 3. Technical Plan
_Written by `architect` (Phase 3): approach, slice table (with wave and risk), AC traceability, risks. One spec per slice in `slices/slice-<id>.md`._

Plan (approach, slice table, AC traceability, pending confirmations, risks): `/home/jarloyz/estudio/pixelforge-app/.masflow/slices/plan.md`. DECISIONS rows #52-#64 to append in slice 1: `/home/jarloyz/estudio/pixelforge-app/.masflow/slices/decisions.md`.

| # | Title | Project | Executor | Wave | Risk | Status | Branch | Retries |
|---|---|---|---|---|---|---|---|---|
| 1 | Persistence: webhook_events, ledger_entries, generation result columns, DECISIONS #52-#64 | pixelforge | executor_laravel | 1 | high | closed | masflow/HU4-HU5 | 0 |
| 2 | ApplyProviderUpdate: transition + charge in one transaction | pixelforge | executor_laravel | 2 | high | closed | masflow/HU4-HU5 | 0 |
| 3 | Webhook endpoint: HMAC, inbox, 204, misbehaviour tests | pixelforge | executor_laravel | 3 | high | closed | masflow/HU4-HU5 | 0 |
| 4 | History page with 3 s polling | pixelforge | executor_laravel | 4 | high | closed | masflow/HU4-HU5 | 0 |
| 5 | Stuck poller every minute + next_submit_at | pixelforge | executor_laravel | 5 | high | closed | masflow/HU4-HU5 | 0 |
| fix-1 | Story-close findings: no second submit chain, https-only image test, mismatch log, delivery-attempt bound, sign-before-decode test | pixelforge | executor_laravel | 6 | high | closed | masflow/HU4-HU5 | 0 |
| fix-2 | Re-audit follow-ups: markFailed keeps an accepted submit, DECISIONS #62/#44 wording | pixelforge | executor_laravel | 7 | high | closed | masflow/HU4-HU5 | 0 |

## 4. Execution Log
_Append-only, one short line per result, written by `masflow.py log`: `- <date> <agent[:mode]> <status> — <summary>`._
- 2026-12-01 architect warnings — slice 1: story B draft activated: story.md (AC1-14), plan.md, decisions #52-#64, 5 slice specs; 6 rows pending Human (#58,#59,#61-#64)
- 2026-12-01 executor_laravel success — slice 1: 9 files, 5 tests, red run seen, 99 green, pint+phpstan clean; DECISIONS #52-#64 appended
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice 1: commit 13fa5f4 (9 files)
- 2026-12-01 masflow:checks success — slice 1: pixelforge: 1 slice checks passed
- 2026-12-01 masflow success — slice 2: story B slice 1 closed (13fa5f4, checks green)
- 2026-12-01 executor_laravel success — slice 2: ApplyProviderUpdate + 12 test methods (27 cases), red run seen, 126 green, pint+phpstan clean
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice 2: commit bf83b3b (2 files)
- 2026-12-01 masflow:checks success — slice 2: pixelforge: 1 slice checks passed
- 2026-12-01 masflow success — slice 3: story B slice 2 closed (bf83b3b, checks green)
- 2026-12-01 executor_laravel success — slice 3: webhook verifier+controller+route outside web group, 35 tests (red first), full Feature+Unit 315 passed/2 skipped, pint+phpstan clean
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice 3: commit 1ca5016 (6 files)
- 2026-12-01 masflow:checks success — slice 3: pixelforge: 1 slice checks passed
- 2026-12-01 masflow success — slice 4: story B slice 3 closed (1ca5016, checks green)
- 2026-12-01 executor_laravel success — slice 4: history page + 3s polling, 7 tests (red first), 120 related green, build/types/check/pint/phpstan green; deviations: flash status prop, 4 redirect assertions
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice 4: commit 7fe2ad6 (6 files)
- 2026-12-01 masflow:checks success — slice 4: pixelforge: 1 slice checks passed
- 2026-12-01 masflow success — slice 5: story B slice 4 closed (7fe2ad6, checks green)
- 2026-12-01 executor_laravel success — slice 5: poller + command every minute + next_submit_at, 13 tests (red first), 338 passed/2 skipped, pint+phpstan clean
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice 5: commit 8b29023 (6 files)
- 2026-12-01 masflow:checks success — slice 5: pixelforge: 1 slice checks passed
- 2026-12-01 masflow success — story B slice 5 closed (8b29023, checks green); story close: security (full review, HU4) + guard story_audit + tester
- 2026-12-01 tester success — story B close: 340 tests (338 pass, 2 pre-existing skips, 0 fail); types/lint/schedule/route clean; AC1-14 mapped, AC11 interval manual
- 2026-12-01 guard:story_audit warnings — guard story_audit HU4-HU5: 0 critical, 2 info (AC1 sign-before-decode ordering untested; event inserted before dispatch, poller backstops); AC2-14 proven
- 2026-12-01 security:story_audit warnings — slice fix-1: security full review HU4-HU5: 0 critical; W1 second submit chain under queue backlog, W2 no negative test for https-only image_url; 4 info -> fix-1 (W1, W2, I2, I4 + guard ordering…
- 2026-12-01 masflow success — slice 1 status corrected to closed (closed earlier; a combined log call recorded only the next slice)
- 2026-12-01 masflow success — slice 2 status corrected to closed (closed earlier; a combined log call recorded only the next slice)
- 2026-12-01 masflow success — slice 3 status corrected to closed (closed earlier; a combined log call recorded only the next slice)
- 2026-12-01 masflow success — slice 4 status corrected to closed (closed earlier; a combined log call recorded only the next slice)
- 2026-12-01 executor_laravel success — slice fix-1: story B fix-1: 9 files (1 extra: PollStuckGenerations), 7 tests, red 4 then green, 347 passed/2 skipped, pint+phpstan clean; dueAt mechanism in SubmitGeneration
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice fix-1: commit a851883 (9 files)
- 2026-12-01 masflow:checks success — slice fix-1: pixelforge: 1 slice checks passed
- 2026-12-01 masflow success — slice fix-1: story B fix-1 closed (a851883, checks green); scoped re-audit guard+security on 8b29023..a851883
- 2026-12-01 guard:story_audit warnings — guard re-audit story B fix-1: info resolved, mechanism and 7 tests sound; warning: reword DECISIONS #62 (and #44 dueAt clause)
- 2026-12-01 security:story_audit success — slice fix-2: security re-audit story B fix-1: W1 W2 I2 I4 closed; info: markFailed ignores provider_id (rare concurrent case) -> fix-2 with DECISIONS #62 rewording
- 2026-12-01 executor_laravel success — slice fix-2: story B fix-2: markFailed keeps accepted submit (red then green), DECISIONS #62/#44 reworded, 348 passed/2 skipped, pint+phpstan clean
- 2026-12-01 masflow:commit_slice warnings — pixelforge: slice fix-2: commit 4d7091f (3 files)
- 2026-12-01 masflow:checks success — slice fix-2: pixelforge: 1 slice checks passed
- 2026-12-01 masflow success — slice fix-2: story B fix-2 closed (4d7091f, checks green); gates green (guard, security, tester); merging with git at the Human's request
- 2026-12-01 documenter success — Phase 6 light HU4-HU5: history, maps, lessons R7-R8, board Done + 4 Inbox cards
- 2026-12-01 masflow:archive_story success — story HU4-HU5 archived

## 5. Open Issues
_Unresolved findings (one line each: gate, severity, file:line, required action) and questions for the Human._
