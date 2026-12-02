# Slice 4 — RequestGeneration, estimate endpoint, Generate page   (HU2-HU3 · pixelforge · Application + Http + UI · risk: high)

Paths are under `/home/jarloyz/estudio/pixelforge-app/web`. TDD. core_architecture §4.8; DECISIONS #3, #17, #37, #45, #46.

- **Create/modify:**
  - `app/Application/GetPricing.php` — `handle(): array`: `Cache::remember('pixelforge.pricing', 300, ...)` around `ImageProvider::getPricing()`. A `PixelforgeError` is neither cached nor caught here.
  - `app/Application/RequestGeneration.php` — `handle(User $user, string $prompt, string $size, string $quality, array $referenceImages): Generation`. Pricing via `GetPricing`, then `PricingService::estimate(...)`, creates the row (`status` queued, `estimate_min_nanodollars` = `price_min`, `estimate_max_nanodollars` = `price_max`, `user_id` from `$user`), then dispatches `SubmitGeneration` with the row id. If pricing throws, nothing is created or dispatched.
  - `app/Http/Controllers/GenerationController.php` — thin:
    - `create()`: Inertia `Generate` with props `sizes`, `qualities`, `maxReferenceImages`, `maxPromptCharacters` (from `GenerationOptions`), `status` (`session('status')`).
    - `estimate(Request)`: JSON `{"min": "...", "max": "..."}` = `price_min` / `price_max` via `Money::toDecimalString()`. Pricing failure (`PixelforgeError` or `InvalidArgumentException`): 503 JSON `{"message": "..."}`.
    - `store(Request)`: calls `RequestGeneration`, redirects to `generations.create` with flash `status`. Pricing failure: `ValidationException::withMessages(['pricing' => ...])`.
  - `routes/web.php` — in the existing `['auth', 'verified']` group: `GET /generate` → `create` (`generations.create`); `POST /generations/estimate` → `estimate` (`generations.estimate`, `throttle:120,1`); `POST /generations` → `store` (`generations.store`).
  - `resources/js/pages/Generate.vue` — prompt textarea with character counter, size and quality selects, up to 4 URL inputs (add/remove), submit, line "Estimated cost: between $X and $Y", validation errors, `status` flash. Style of `Dashboard.vue` (breadcrumbs, `Head`). Submit with Inertia `useForm` to the Wayfinder `store` route.
  - Sidebar: add "Generate" to the main nav of the starter's `AppSidebar` (under `resources/js/components/`; verify the path first).
  - `tests/Feature/Generation/GenerateTest.php` — see Tests.
- **Read before editing:** `routes/web.php`; `resources/js/pages/Dashboard.vue`; `resources/js/pages/settings/Profile.vue` (form, errors); `app/Domain/Pricing/PricingService.php`; `tests/Feature/DashboardTest.php` (assertion style).
- **Validation (`$request->validate` in the controller):**
  - `store`: `prompt` required string max 4000; `size` in `SIZES`; `quality` in `QUALITIES`; `reference_images` array max 4 (absent = `[]`); `reference_images.*` required string, `url:http,https`, max 2048.
  - `estimate`: `prompt` nullable string max 4000 (null = `''`); `size`, `quality` as above; `reference_image_count` integer 0..4.
  - String `max` counts characters, like `mb_strlen`. The framework trims the prompt; the trimmed text is what is estimated, stored and sent.
- **Page behaviour:**
  - On a change of prompt, size, quality or number of non-empty URLs: wait 300 ms, POST the estimate, show both strings as received with a `$` prefix. No arithmetic, `parseFloat` or `.length`-based cost in JavaScript (the counter may use `[...prompt].length`).
  - Only the latest request's answer is shown. While loading or failed, show "Calculating…" or the server message, never a stale number.
  - Estimate call: JSON POST with CSRF, by Inertia 3 `useHttp` if `@inertiajs/vue3` exports it, else `fetch` with `X-XSRF-TOKEN` from the `XSRF-TOKEN` cookie. URLs from Wayfinder (`sail artisan wayfinder:generate`), never hand-written.
  - Empty URL inputs are removed before submit.
- **Tests (`GenerateTest`; one `Http::fake()` per method, R1; pricing fake = the fixture at `https://pixelforge.test/v1/pricing`; `Queue::fake()` in every `store` test, the test queue is `sync`):**
  - `test_guest_is_redirected` (AC7; provider: the three routes → login)
  - `test_generate_page_renders_with_options`
  - `test_estimate_returns_the_docs_range` (AC13; 400 chars, high, 1536x1024, count 2 → `0.357781250` / `0.467343750`)
  - `test_estimate_counts_unicode_characters` (four emoji = four ASCII letters)
  - `test_estimate_rejects_invalid_input` (422)
  - `test_pricing_is_fetched_once_in_5_minutes` (AC13; two calls → 1 request; after `travel(301)->seconds()` → 2)
  - `test_pricing_unavailable_gives_a_readable_error` (AC13; pricing 503 → 503 with `message`)
  - `test_store_creates_a_queued_generation_and_dispatches_submit` (AC7; one row, `user_id` = actor, estimates 357781250 / 467343750, `provider_id` null; `SubmitGeneration` pushed once with that id)
  - `test_store_rejects_invalid_input_and_creates_nothing` (AC7; provider: empty prompt, 4001 chars, bad size, bad quality, 5 URLs, `ftp://` URL, non-URL)
  - `test_store_ignores_id_and_user_id_from_input` (owner = signed-in user)
  - `test_store_without_pricing_creates_nothing` (AC13; error on `pricing`, no row, nothing pushed)
- **Test infrastructure:** `Tests\TestCase` + `RefreshDatabase`; `User::factory()->create()` + `actingAs`; `postJson` for JSON calls.
- **Done when:** `GenerateTest` is green, `./vendor/bin/sail npm run build` passes, and the page shows the docs' range by hand.
