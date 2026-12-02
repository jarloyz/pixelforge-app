# Board

> The task flow of the workspace. Each card: `- [<ID>] <title> · cap: <CAP-ID> · track: <fast|standard|full|?> · <link to plan/doc>`.
> Cards move: Inbox → Ready → In Progress → Done (or Blocked). **WIP limit: 1 in progress** (the story in `handoff.md`).
> Who moves cards: planner/documenter add to Inbox; the Human prioritizes Inbox → Ready; the orchestrator moves Ready/Inbox → In Progress when a story starts and → Blocked when stuck; the documenter moves to Done in Phase 6.
> A goal too big for one story is an epic: the planner writes the first story and adds the rest to Ready with `· epic: <name>`.
> Start a card with `/masflow <ID or title>`.

## In Progress
- [HU1] Base: scaffold Laravel + Inertia/Vue, config/services.php, PixelforgeClient con errores tipados · cap: CAP-PROVIDER-01 · track: standard · docs/PLAN.md §4 · bloqueada por `git init` · nota (map 2026-12-01): el scaffold ya existe en web/ y el repo ya tiene un commit · nota (2026-12-01): historia iniciada; el planner la clasificó como track full, opción A (cliente concreto mínimo)

## Blocked

## Ready

## Inbox
- [HU2] Dinero: Money (nanodólares), PricingService estimate/actual/markup, tests primero · cap: CAP-BILLING-01 · track: standard · docs/PLAN.md §2 y §4
- [HU3] Crear generación: página con estimado en vivo, fila local queued + SubmitGenerationJob · cap: CAP-GEN-01 · track: standard · docs/PLAN.md §4
- [HU4] Webhook: firma HMAC, inbox webhook_events, ApplyGenerationUpdate con transición y cobro · cap: CAP-GEN-02 · track: standard · docs/PLAN.md §4
- [HU5] Historial: lista con estado, estimado, costo real, imagen y error; polling en UI y en scheduler · cap: CAP-GEN-03 · track: standard · docs/PLAN.md §4
- [HU6] Deploy en subdominio aislado, con ~10 generaciones variadas · cap: CAP-OPS-01 · track: standard · docs/PLAN.md §4 y §5
- [HU7] (bonus) Reporte de admin por día UTC y usuario, comparado con /v1/usage · cap: CAP-ADMIN-01 · track: standard · docs/PLAN.md §4 · después de HU1–HU6
- [HU8] (bonus) Saldos: comprar créditos, reserva del máximo estimado, bloqueo · cap: CAP-BILLING-02 · track: standard · docs/PLAN.md §4 · después de HU1–HU6
- [MAP-1] Starter kit: `verified` middleware en dashboard/settings sin verificación de email habilitada, y User referencia campos two_factor_* sin migración · cap: CAP-SHELL-01 · track: fast · decidir si se quita o se habilita (config/fortify.php:145-148, routes/web.php:7-9)
- [MAP-2] compose.yaml solo tiene laravel.test y pgsql; core_architecture.md:9 lista worker de cola y scheduler · cap: CAP-OPS-01 · track: standard · alinear antes de HU3/HU5
- [IDEA-1] Interfaz `ImageProvider` + binding en el contenedor, con `PixelforgeClient` como implementación (entra con su primer consumidor, HU3) · cap: CAP-PROVIDER-01 · track: ? · from HU1
- [IDEA-2] Endpoints del cliente fuera de HU1: `GET /v1/pricing` (HU2/HU3), `GET /v1/usage` (HU7), `GET /v1/generations` (lista) · cap: CAP-PROVIDER-01 · track: ? · from HU1
- [IDEA-3] Alinear docs con HU1: docs/PLAN.md §4 HU1 y product_map CAP-PROVIDER-01 listan 5 errores tipados, sin `ConcurrencyLimited` ni la base `PixelforgeError` · cap: CAP-PROVIDER-01 · track: fast · from HU1

## Done
_Most recent first; keep the last 20 (full record in history.md)._
