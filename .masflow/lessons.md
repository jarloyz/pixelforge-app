# Lessons Learned

> Maintained by the `documenter`. **Active Rules are binding** for the roles they name and are audited by the `guard`.
> A cause seen 2+ times is promoted — to a **deterministic check** when a tool can detect it (card `CHECK-<n>`), to an Active Rule otherwise.
> Active Rules have a budget (`masflow.py check`): to add one beyond it, first merge, retire or graduate another.

## Active Rules
_Format: `- R<n> [roles: executor, guard] <one imperative, checkable sentence> (HU-XXX)`. Roles: any agent name, or `all`._

- R1 [roles: executor, guard] Never call `Http::fake()` twice in one test method (Laravel appends stubs and the first match wins, so the second scenario never runs): use a data provider with one fake per scenario and assert each scenario reached its branch (HU1)
- R2 [roles: orchestrator] Create the story branch with `masflow.py git create-branch` BEFORE any `masflow.py log` call of the story, because `log` writes tracked `.masflow` files and `create-branch` refuses a dirty tree (HU1)
- R3 [roles: orchestrator] At story close, before merge, ask the Human to review the whole story diff (`git diff main...masflow/<story>`); the per-slice approval question must say the changes are uncommitted and visible in Source Control (HU1)
- R4 [roles: planner, architect] When a capability needs a `test_groups` entry in `masflow.config.json`, plan it as a Human task that is done before story close (HU1)
- R5 [roles: executor] Run the new tests red before implementing and report the red run; if none was seen, say so (HU2-HU3)
- R6 [roles: architect, security] Laravel `throttle` middleware without a prefix shares one per-user counter across routes: give each throttled route its own prefix (HU2-HU3)

## Escapes
_Defects no gate caught (verify regressions, bugs found by the Human): `- <date> <test or symptom> — story HU-XXX — missed by: <gate> — why — action: <CHECK-n | R<n> | test group | none>`._

## Retired
_Rules removed from Active Rules: `- R<n> <rule> — retired <date>: <now enforced by check X | merged into R<m> | not seen in 10 stories>`._

## Log
_One line per rejection: `- <date> HU-XXX slice N — <gate>: <cause>`._
- 2026-12-01 HU1 plan — guard plan_review: slice-2 returned a top-level JSON list against the 2xx-object decision, plus 6 warnings (risk of slices 3-4, DECISIONS rows late, #23 wording, test_groups missing, 2 untested behaviours); resolved in plan rev 1 (R4)
- 2026-12-01 HU1 plan — security threat_model: 5 required controls (RC1-RC5: key out of trace args, wrong-type error bodies, empty-key redaction, no redirects, non-printing env asserts); applied in plan rev 1
- 2026-12-01 HU1 slice 2 — guard code_audit: three tests called `Http::fake()` twice, so the second scenario never ran (R1)
- 2026-12-01 HU1 story close — tester: AC16 has no PHPUnit test; accepted as a document check (plan §3), no rule
- 2026-12-01 HU1 story close — orchestrator: `create-branch` refused a dirty tree because earlier `log` calls wrote tracked `.masflow` files (R2)
- 2026-12-01 HU1 story close — security: secrets grep `PIXELFORGE_API_KEY=.+` matches the test regex at `PixelforgeConfigTest.php:90` (false positive; board SECRETS-GREP)
- 2026-12-01 HU2-HU3 slice 1 — executor: no separate red test run (R5)
- 2026-12-01 HU2-HU3 story close — guard: Retry-After capped at 120 s contradicted AC9; fixed in fix-1
- 2026-12-01 HU2-HU3 story close — security: no throttle on POST /generations (W1) and Retry-After 0 hot loop (W2); fixed in fix-1
- 2026-12-01 HU2-HU3 fix-1 — security: store and estimate shared one throttle counter (R6), absurd Retry-After overflow; fixed in fix-2
