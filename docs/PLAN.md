# PromptEdit · Prueba Pixelforge: plan para MAS-Flow (30-nov-2026)

Spec completa: [SPEC.md](SPEC.md). Repo de trabajo: `~/estudio/pixelforge-app` (público en GitHub al final). Deploy: subdominio aislado en servidor propio.

**Regla de oro:** te van a pedir **explicar y extender el código en vivo**. Lee cada diff antes de aprobarlo. Si algo no lo puedes explicar, pide al agente que lo simplifique.

---

## 1. El problema en una frase

Un usuario pide una imagen, tú la mandas a un proveedor lento y poco confiable, y le cobras **exactamente** costo × 1.25 **una sola vez**, aunque el proveedor falle, se sature o te mande los avisos repetidos y desordenados.

Lo difícil no es la UI. Son cuatro cosas:

| # | Problema | Por qué es difícil |
|---|---|---|
| 1 | **Dinero exacto** | Precios en fracciones de centavo. Parte del costo (texto ±15% y tokens de "razonamiento") solo se sabe al terminar. Los floats tienen error. |
| 2 | **Máquina de estados** | `queued → processing → succeeded \| failed`. Los estados finales nunca retroceden, aunque llegue un `processing` atrasado. |
| 3 | **Webhooks "al menos una vez", en cualquier orden** | Duplicados, desordenados, e incluso antes de que tu POST termine. Hay que verificar firma. Hay que contestar en menos de 10 s. |
| 4 | **Envío confiable** | 429 (60/min, 3 simultáneas, 500/día) y 503 aleatorios. Los reintentos llevan `Idempotency-Key` para no crear dos generaciones. |

---

## 2. Cálculos de dinero (verifícalos a mano)

- **Tarifas:** van en USD por 1M de tokens (`"12.50"`).
  - Por token: 12.50 / 1,000,000 USD = **12,500 nanodólares** (tarifa × 1000).
  - Usa **enteros en nanodólares** (`bigint`), o `brick/math` BigDecimal si una tarifa trae más de 3 decimales.
- **Costo real:** Σ (tokens de cada tipo × tarifa).
  - Usa las tarifas **que vienen en la generación** (`rates`, fijadas al crearla), **no** las de `/v1/pricing` de hoy.
- **Precio al usuario:** costo × 1.25 (= costo × 5 / 4).
  - Decide cómo redondear. Recomendación: guarda nanodólares y redondea **hacia arriba** al nanodólar.
  - Muestra USD con 4–6 decimales y deja la decisión en `DECISIONS.md`.
- **Estimado antes de enviar:** usa `/v1/pricing` (sin auth; cachéalo unos minutos).
  - **Texto:** ceil(caracteres/4), con un rango de ±15%.
  - **Imágenes de referencia:** 765 × n.
  - **Salida:** exacta por calidad y tamaño.
  - **Razonamiento:** rango mín–máx por calidad.
  - Muestra **"entre $X y $Y"** (los dos × 1.25).
- **Prueba de humo:** el ejemplo de la doc debe dar costo máximo **0.373875000** (high, 1536x1024, 400 caracteres, 2 imágenes). Con 25% de margen: **0.46734375**.
- **Si falla, cuesta 0.** Se factura el **día UTC en que terminó** (`completed_at`), no el día en que se creó. Esto importa para cuadrar con `/v1/usage`.

---

## 3. Decisiones que vas a defender en la entrevista (escríbelas en `DECISIONS.md`)

| Decisión | Opciones | Recomendación |
|---|---|---|
| Cómo guardar dinero | float / decimal(20,9) / bigint nanodólares | **bigint nanodólares** + objeto `Money` |
| Redondeo del 25% | arriba / bancario / guardar fracción | **arriba al nanodólar** (nunca cobrar de menos) |
| Qué estimado mostrar | punto medio / rango / máximo | **rango**, y el máximo como "hasta" |
| Identificar la generación en el webhook | id de Pixelforge / tu id en `metadata` | **los dos**: creas tu registro local **antes** del POST, con un UUID que va como `Idempotency-Key` y `metadata.local_id`. Así un webhook que llega antes de la respuesta encuentra su fila. |
| Deduplicar webhooks | caché / tabla con índice único | **tabla `webhook_events` con `event_id` único** (insert-or-ignore) |
| No cobrar dos veces | flag / índice único | **tabla `ledger_entries` con (`generation_id`, `type`) único**, en la misma transacción que el cambio a `succeeded`, con `lockForUpdate` en la generación |
| Estados fuera de orden | aplicar el último que llegue / rango de estados | **solo avanzar**: queued(0) < processing(1) < final(2); nunca salir de un final |
| Envío y reintentos | síncrono en el request / job en cola | **job en cola**: respeta `Retry-After`, backoff y máximo de intentos (p. ej. 5); siempre el mismo `Idempotency-Key`. Concurrencia 3: el job se re-encola. Límite diario: falla visible y sin cobro. 400/422: falla local con el mensaje. |
| Si nunca llega el webhook | nada / polling | **scheduler cada minuto**: las generaciones `queued/processing` con más de 2 min se consultan con `GET /v1/generations/{id}` y pasan por el mismo código de transición |
| Estado en vivo en la UI | polling Inertia / websockets (Reverb) | **polling** con `router.reload({ only: ['generations'] })` cada 3 s mientras haya pendientes (simple de explicar) |
| Imágenes que expiran a las 24 h | descargarlas / dejarlas | **dejarlas** (la spec lo permite); dilo en `DECISIONS.md` |

---

## 4. Historias para MAS-Flow (track `standard`, pack `laravel`)

1. **HU1 · Base.**
   - Laravel 12 con el starter kit de **Vue + Inertia** (trae login).
   - `config/services.php` con `pixelforge.key`, `webhook_secret` y `base_url`.
   - `PixelforgeClient` (Http::) con errores tipados: `RateLimited(retryAfter)`, `Overloaded`, `Validation`, `ContentPolicy`, `DailyLimit`.
2. **HU2 · Dinero (con tests primero).**
   - `Money` (nanodólares) y `PricingService::estimate(prompt, size, quality, refs)` que devuelve mínimo y máximo.
   - `PricingService::actual(usage, rates)` y `markup()`.
   - Tests con el ejemplo de la doc (0.373875000) y con el `usage` del ejemplo de respuesta.
3. **HU3 · Crear generación.**
   - Página con prompt, tamaño, calidad y hasta 4 URLs, con el estimado en vivo.
   - Al enviar: fila local `queued` + `SubmitGenerationJob` (idempotente, con reintentos).
4. **HU4 · Webhook.**
   - Ruta **fuera de CSRF**. Verificación HMAC sobre el **body crudo**, con `hash_equals` y ±300 s.
   - Inserta en `webhook_events`; si ya existía, contesta 200 sin hacer nada.
   - Contesta 204 rápido y despacha `ApplyGenerationUpdate`, que hace la transición y el cobro en una transacción.
5. **HU5 · Historial.**
   - Lista con estado, estimado, costo real, imagen y error legible.
   - Polling en la UI y polling de respaldo en el scheduler.
6. **HU6 · Deploy** en el subdominio aislado:
   - BD propia y HTTPS.
   - `queue:work` con supervisor/systemd.
   - `schedule:run` en cron.
   - Una API key **solo para producción**.
   - Dejar unas 10 generaciones variadas.
7. **HU7 · (bonus) Reporte de admin.** Por día UTC (`completed_at`) y por usuario: cobrado, costo del proveedor y ganancia. Un botón "comparar con Pixelforge" llama a `/v1/usage` y marca diferencias.
8. **HU8 · (bonus) Saldos.**
   - Botón "Comprar créditos" falso.
   - Al enviar, **reserva el máximo estimado**; al terminar, cobra el real y libera la diferencia; si falla, libera todo.
   - Si no alcanza, bloquea.

---

## 5. Pruebas a propósito antes de entregar

| Prompt con… | Debe pasar |
|---|---|
| `[blocked]` | Error claro al usuario, nada creado, $0 |
| `[overloaded]` | Reintenta con el mismo `Idempotency-Key`; si se acaban los intentos, error claro, $0 |
| `[fail]` | Termina `failed`, $0, mensaje legible |
| `[duplicate]` | Un solo cobro (revisa la tabla `ledger_entries`) |
| `[slow]` | Se queda en `processing` 60–90 s y luego termina bien |
| 4 a la vez | La cuarta espera (concurrencia 3) y luego sale |
| Reenviar un evento desde el panel de Pixelforge | No cambia nada (deduplicado) |
| Al final | La suma de "costo proveedor" de producción = `total.cost_usd` de `/v1/usage` **al nanodólar** |

---

## 6. Cómo medimos el tiempo

- **Diario del hub:** línea `abierto` al empezar cada fase y `hecho` al terminar.
- **`masflow.py stats`:** tiempo por historia y por agente.
- **Meta:** entender y decidir (~1–1.5 h), HU1–HU6 (~4–6 h con revisión), bonus si queda energía. Entregar en **1–2 días**.

## 7. Entrega (formulario)

- **Repo público:** con README breve (cómo correrlo) y `DECISIONS.md`.
- **URL del deploy:** con generaciones hechas.
- **Correo de la cuenta de Pixelforge:** el de tu cuenta.
- **Revisa antes de subir:** que no haya `.env` ni datos del servidor en el repo.
