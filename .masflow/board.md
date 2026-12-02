# Board

> The task flow of the workspace. Each card: `- [<ID>] <title> · cap: <CAP-ID> · track: <fast|standard|full|?> · <link to plan/doc>`.
> Cards move: Inbox → Ready → In Progress → Done (or Blocked). **WIP limit: 1 in progress** (the story in `handoff.md`).
> Who moves cards: planner/documenter add to Inbox; the Human prioritizes Inbox → Ready; the orchestrator moves Ready/Inbox → In Progress when a story starts and → Blocked when stuck; the documenter moves to Done in Phase 6.
> A goal too big for one story is an epic: the planner writes the first story and adds the rest to Ready with `· epic: <name>`.
> Start a card with `/masflow <ID or title>`.

## In Progress

## Blocked

## Ready

## Inbox
- [HU1] Base: scaffold Laravel + Inertia/Vue, config/services.php, PixelforgeClient con errores tipados · cap: ? · track: standard · docs/PLAN.md §4 · bloqueada por `git init`
- [HU2] Dinero: Money (nanodólares), PricingService estimate/actual/markup, tests primero · cap: ? · track: standard · docs/PLAN.md §2 y §4
- [HU3] Crear generación: página con estimado en vivo, fila local queued + SubmitGenerationJob · cap: ? · track: standard · docs/PLAN.md §4
- [HU4] Webhook: firma HMAC, inbox webhook_events, ApplyGenerationUpdate con transición y cobro · cap: ? · track: standard · docs/PLAN.md §4
- [HU5] Historial: lista con estado, estimado, costo real, imagen y error; polling en UI y en scheduler · cap: ? · track: standard · docs/PLAN.md §4
- [HU6] Deploy en subdominio aislado, con ~10 generaciones variadas · cap: ? · track: standard · docs/PLAN.md §4 y §5
- [HU7] (bonus) Reporte de admin por día UTC y usuario, comparado con /v1/usage · cap: ? · track: standard · docs/PLAN.md §4 · después de HU1–HU6
- [HU8] (bonus) Saldos: comprar créditos, reserva del máximo estimado, bloqueo · cap: ? · track: standard · docs/PLAN.md §4 · después de HU1–HU6

## Done
_Most recent first; keep the last 20 (full record in history.md)._
