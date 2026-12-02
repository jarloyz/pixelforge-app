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
- [DEPLOY-PROD] El Human despliega siguiendo el README y ejecuta docs/MANUAL_TESTS.md (~10 generaciones y conciliación) · cap: CAP-OPS-01 · track: fast · from HU6
- [DEPENDABOT] web/.github/dependabot.yml no lo lee GitHub: moverlo a la raíz con directory /web o borrarlo · cap: CAP-OPS-01 · track: fast · from HU6
- [PUBLISH-HYGIENE] Antes de hacer público el repo: decidir sobre el email de autor en los commits y las rutas locales absolutas en .masflow y archive · cap: CAP-OPS-01 · track: fast · from HU6
- [HU7] (bonus) Reporte de admin por día UTC y usuario, comparado con /v1/usage · cap: CAP-ADMIN-01 · track: standard · docs/PLAN.md §4 · después de HU1–HU6
- [HU8] (bonus) Saldos: comprar créditos, reserva del máximo estimado, bloqueo · cap: CAP-BILLING-02 · track: standard · docs/PLAN.md §4 · después de HU1–HU6
- [MAP-1] Starter kit: `verified` middleware en dashboard/settings sin verificación de email habilitada, y User referencia campos two_factor_* sin migración · cap: CAP-SHELL-01 · track: fast · decidir si se quita o se habilita (config/fortify.php:145-148, routes/web.php:7-9)
- [MAP-2] compose.yaml solo tiene laravel.test y pgsql; core_architecture.md:9 lista worker de cola y scheduler · cap: CAP-OPS-01 · track: standard · alinear antes de HU3/HU5
- [IDEA-2] Endpoints del cliente fuera de HU1: `GET /v1/pricing` (HU2/HU3), `GET /v1/usage` (HU7), `GET /v1/generations` (lista) · cap: CAP-PROVIDER-01 · track: standard · from HU1 · nota (2026-12-01): track asignado por el Human al cerrar HU1
- [IDEA-3] Alinear docs con HU1: docs/PLAN.md §4 HU1 y product_map CAP-PROVIDER-01 listan 5 errores tipados, sin `ConcurrencyLimited` ni la base `PixelforgeError` · cap: CAP-PROVIDER-01 · track: fast · from HU1
- [SECRETS-GREP] El check determinista de secretos `PIXELFORGE_API_KEY=.+` coincide con el regex del test en web/tests/Feature/Pixelforge/PixelforgeConfigTest.php:90 (falso positivo); el Human afina el patrón en masflow.config.json · cap: CAP-PROVIDER-01 · track: fast · from HU1
- [CONFIG-TESTGROUPS] Tarea del Human: añadir en masflow.config.json `test_groups` `CAP-PROVIDER-01` → [tests/Feature/Pixelforge, tests/Unit/Pixelforge] · cap: CAP-PROVIDER-01 · track: fast · from HU1
- [DECISIONS-WORDING] DECISIONS.md: filas #22/#25 con el Why citado literal, #31 con Why escueto, redacción de #30 vs #33 · cap: CAP-PROVIDER-01 · track: fast · from HU1 (guard story_audit, info)
- [CHECK-GENERATE-PAGE] El Human prueba /generate a mano en un navegador (estimado en vivo, envío, errores); la página no se ha verificado en navegador y no tiene test de frontend · cap: CAP-GEN-01 · track: fast · from HU2-HU3
- [RETRY-AFTER-BOUND] El Human confirma el tope de 1 h para Retry-After del proveedor (DECISIONS #43) · cap: CAP-GEN-01 · track: fast · from HU2-HU3
- [GLOBAL-SPEND-CAP] No hay tope global ni diario de gasto entre usuarios y el registro está abierto · cap: CAP-GEN-01 · track: standard · from HU2-HU3 (security)
- [WEBHOOK-THROTTLE] El Human decide el throttle del webhook (DECISIONS #52) antes del deploy · cap: CAP-GEN-02 · track: fast · from HU4-HU5
- [CHECK-HISTORY-POLLING] El Human prueba a mano el polling de 3 s en /history (estado, costo, imagen) · cap: CAP-GEN-03 · track: fast · from HU4-HU5
- [PENDING-DECISIONS-B] El Human confirma DECISIONS #58, #59, #61, #62, #63, #64 · cap: CAP-GEN-02 · track: fast · from HU4-HU5
- [RETENTION] webhook_events.payload, jobs y failed_jobs guardan prompts y URLs de imagen firmadas sin política de retención · cap: CAP-GEN-02 · track: standard · from HU4-HU5 (security)

## Done
_Most recent first; keep the last 20 (full record in history.md)._
- [HU6] Deploy en subdominio aislado, con ~10 generaciones variadas · cap: CAP-OPS-01 · track: standard · docs/PLAN.md §4 y §5 · nota (2026-12-01, Human): historia C; el Human prepara el servidor en paralelo desde ya; HU7/HU8 solo si sobra tiempo · nota (2026-12-01): la preparación del repo está mergeada a main (README, docs/MANUAL_TESTS.md, deploy/, CI en la raíz sobre PostgreSQL, DECISIONS #65-#71); el deploy es tarea del Human (ver DEPLOY-PROD); ver history.md
- [CI-PGSQL] web/.github/workflows/tests.yml no tiene servicio pgsql mientras los tests corren sobre PostgreSQL (DECISIONS #19) · cap: CAP-OPS-01 · track: fast · from HU1 · nota (2026-12-01): hecha dentro de HU6 (CI movido a la raíz con servicio PostgreSQL 18); ver history.md
- [HU4] Webhook: firma HMAC, inbox webhook_events, ApplyGenerationUpdate con transición y cobro · cap: CAP-GEN-02 · track: standard · docs/PLAN.md §4 · nota (HU1 close): los nombres de clase siguen docs/ARCHITECTURE.md donde difiera de PLAN.md solo si una decisión del Human lo dice (no decidido aquí) · nota (HU1 close): revisión de seguridad completa solo en HU4 · nota (2026-12-01, Human): historia B = HU4+HU5; nombres de docs/ARCHITECTURE.md (ApplyProviderUpdate) · nota (2026-12-01): historia B iniciada en rama masflow/HU4-HU5, track full · nota (2026-12-01): historia B mergeada a main (merge a87d7a1); ver history.md
- [HU5] Historial: lista con estado, estimado, costo real, imagen y error; polling en UI y en scheduler · cap: CAP-GEN-03 · track: standard · docs/PLAN.md §4 · nota (2026-12-01, Human): historia B = HU4+HU5; polling de la UI cada 3 s, generación atascada tras 2 min; registrar en DECISIONS · nota (2026-12-01): historia B iniciada en rama masflow/HU4-HU5, track full · nota (2026-12-01): historia B mergeada a main (merge a87d7a1); ver history.md
- [HU2] Dinero: Money (nanodólares), PricingService estimate/actual/markup, tests primero · cap: CAP-BILLING-01 · track: standard · docs/PLAN.md §2 y §4 · nota (2026-12-01, Human): plazo total 4 h; se ejecuta junto con HU3 como historia A (HU2+HU3), proceso ligero · nota (2026-12-01, Human): tarifas decimales → nanodólares con aritmética entera propia, sin paquete (no brick/math); registrar en DECISIONS en el primer slice · nota (2026-12-01): historia A iniciada en rama masflow/HU2-HU3, track full · nota (2026-12-01): historia A mergeada a main por el Human (merge 234bc80); ver history.md
- [HU3] Crear generación: página con estimado en vivo, fila local queued + SubmitGenerationJob · cap: CAP-GEN-01 · track: standard · docs/PLAN.md §4 · nota (HU1 close): los nombres de clase siguen docs/ARCHITECTURE.md donde difiera de PLAN.md solo si una decisión del Human lo dice (no decidido aquí) · nota (HU1 close): proceso ligero desde HU2 (ver history.md) · nota (2026-12-01, Human): historia A = HU2+HU3; nombres de clase de docs/ARCHITECTURE.md (RequestGeneration, SubmitGeneration, ApplyProviderUpdate); valores decididos: tope de 5 intentos del job, espera máx ~10 min por concurrencia, caché de /v1/pricing 5 min; registrar en DECISIONS · nota (2026-12-01): historia A iniciada en rama masflow/HU2-HU3, track full · nota (2026-12-01): historia A mergeada a main por el Human (merge 234bc80); ver history.md
- [IDEA-1] Interfaz `ImageProvider` + binding en el contenedor, con `PixelforgeClient` como implementación (entra con su primer consumidor, HU3) · cap: CAP-PROVIDER-01 · track: standard · from HU1 · nota (2026-12-01): track asignado por el Human al cerrar HU1 · nota (2026-12-01): hecha dentro de la historia A (merge 234bc80); la interfaz vive en app/Application
- [HU3-logging] PixelforgeError traces carry `send()` args (prompt, metadata, idempotency key) when `zend.exception_ignore_args` is off; decidir qué loguea HU3 · cap: CAP-GEN-01 · track: standard · from HU1 (residual risk a) · nota (2026-12-01): hecha dentro de la historia A (merge 234bc80); el job no loguea prompt ni excepción (AC12)
- [TEST-GUARD] Activar `Http::preventStrayRequests()` globalmente en web/tests/TestCase.php y fijar valores falsos `PIXELFORGE_*` en web/phpunit.xml, antes de HU3 · cap: CAP-PROVIDER-01 · track: fast · from HU1 · nota (2026-12-01): hecha dentro de la historia A (merge 234bc80)
- [HU1] Base: scaffold Laravel + Inertia/Vue, config/services.php, PixelforgeClient con errores tipados · cap: CAP-PROVIDER-01 · track: standard · docs/PLAN.md §4 · bloqueada por `git init` · nota (map 2026-12-01): el scaffold ya existe en web/ y el repo ya tiene un commit · nota (2026-12-01): historia iniciada; el planner la clasificó como track full, opción A (cliente concreto mínimo) · nota (2026-12-01): HU1 cerrada y mergeada a main por el Human (merge 338755b, 6 slices + fix-1, DECISIONS #19-#34); ver history.md
