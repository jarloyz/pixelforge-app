# Functional Map

> "What does X?" / "Where is X?" — one entry per canonical component (Action, Service, Job, Gateway, Pipeline).
> Maintained by the `documenter`. Read by `planner`, `researcher` and `architect` to prevent duplicate implementations.
> Production components only (tests are found next to them; do not list test classes). Each entry links its capability: `**Capability:** CAP-...`.
> Paths relative to `/home/jarloyz/estudio/pixelforge-app/web`. Planned components (docs/ARCHITECTURE.md:28-44) are listed in the last section until implemented; names there may change (see product_map gaps).

<!-- Entry template:
### <CanonicalName>
- **Responsibility:** one sentence, no "and".
- **Entry point:** `Class::method` — `/abs/path`
- **Called by:** ...
- **Calls:** ...
- **Status:** active | deprecated | pending-removal
- **Superseded by:** — 
-->

## Auth

### CreateNewUser
- **Responsibility:** creates a user from registration input.
- **Entry point:** `CreateNewUser::create` — `app/Actions/Fortify/CreateNewUser.php`
- **Called by:** Fortify registration (bound in `app/Providers/FortifyServiceProvider.php:43`).
- **Calls:** PasswordValidationRules, ProfileValidationRules, `User`.
- **Status:** active · **Capability:** CAP-AUTH-01
- **Superseded by:** —

### ResetUserPassword
- **Responsibility:** sets a new password from a reset token.
- **Entry point:** `ResetUserPassword::reset` — `app/Actions/Fortify/ResetUserPassword.php`
- **Called by:** Fortify password reset (bound `FortifyServiceProvider.php:42`).
- **Calls:** PasswordValidationRules, `User`.
- **Status:** active · **Capability:** CAP-AUTH-03
- **Superseded by:** —

### FortifyServiceProvider
- **Responsibility:** wires Fortify actions, views and the login rate limiter.
- **Entry point:** `FortifyServiceProvider::boot` — `app/Providers/FortifyServiceProvider.php`
- **Called by:** `bootstrap/providers.php`.
- **Calls:** Fortify, CreateNewUser, ResetUserPassword.
- **Status:** active · **Capability:** CAP-AUTH-01, CAP-AUTH-02, CAP-AUTH-03
- **Superseded by:** —

## Account

### ProfileController
- **Responsibility:** shows, updates and deletes the user profile.
- **Entry point:** `ProfileController::edit|update|destroy` — `app/Http/Controllers/Settings/ProfileController.php` (SRP smell candidate: three actions; standard Laravel resource controller).
- **Called by:** `routes/settings.php:10-11,15`.
- **Calls:** ProfileUpdateRequest, ProfileDeleteRequest.
- **Status:** active · **Capability:** CAP-ACCT-01
- **Superseded by:** —

### SecurityController
- **Responsibility:** shows the security page and updates the password.
- **Entry point:** `SecurityController::edit|update` — `app/Http/Controllers/Settings/SecurityController.php`
- **Called by:** `routes/settings.php:17-22`.
- **Calls:** PasswordUpdateRequest, TwoFactorAuthenticationRequest.
- **Status:** active · **Capability:** CAP-ACCT-02
- **Superseded by:** —

### HandleAppearance
- **Responsibility:** shares the appearance preference with the view.
- **Entry point:** `HandleAppearance::handle` — `app/Http/Middleware/HandleAppearance.php`
- **Called by:** web middleware (`bootstrap/app.php:20-24`).
- **Calls:** —
- **Status:** active · **Capability:** CAP-ACCT-03
- **Superseded by:** —

## Shell

### HandleInertiaRequests
- **Responsibility:** shares global props with Inertia pages.
- **Entry point:** `HandleInertiaRequests::share` — `app/Http/Middleware/HandleInertiaRequests.php`
- **Called by:** web middleware (`bootstrap/app.php`).
- **Calls:** —
- **Status:** active · **Capability:** CAP-SHELL-01
- **Superseded by:** —

## Provider

### PixelforgeClient
- **Responsibility:** calls the Pixelforge API and raises typed errors.
- **Entry point:** `PixelforgeClient::createGeneration` / `::getGeneration` / `::getPricing` (no auth header) — `app/Infrastructure/Pixelforge/PixelforgeClient.php`
- **Called by:** SubmitGeneration and GetPricing through ImageProvider (HU5's poller will).
- **Calls:** Laravel `Http::`, `config('services.pixelforge')`, the Exceptions below.
- **Status:** active · **Capability:** CAP-PROVIDER-01
- **Superseded by:** —

### PixelforgeError
- **Responsibility:** carries a provider or transport failure with HTTP status, provider code (`providerCode`) and message.
- **Entry point:** `PixelforgeError` — `app/Infrastructure/Pixelforge/Exceptions/PixelforgeError.php`
- **Called by:** PixelforgeClient (thrown); also the plain fallback for 401/404/409, unknown codes, other 5xx, 3xx, bad bodies, unset key and transport failures.
- **Calls:** —
- **Status:** active · **Capability:** CAP-PROVIDER-01
- **Superseded by:** —

### RateLimited
- **Responsibility:** signals a 429 `rate_limit_exceeded` with the optional `retryAfter` seconds.
- **Entry point:** `RateLimited` — `app/Infrastructure/Pixelforge/Exceptions/RateLimited.php`
- **Called by:** PixelforgeClient. **Calls:** — (extends PixelforgeError)
- **Status:** active · **Capability:** CAP-PROVIDER-01
- **Superseded by:** —

### ConcurrencyLimited
- **Responsibility:** signals a 429 `concurrency_limit_exceeded` with the optional `retryAfter` seconds.
- **Entry point:** `ConcurrencyLimited` — `app/Infrastructure/Pixelforge/Exceptions/ConcurrencyLimited.php`
- **Called by:** PixelforgeClient. **Calls:** — (extends PixelforgeError, not RateLimited)
- **Status:** active · **Capability:** CAP-PROVIDER-01
- **Superseded by:** —

### Overloaded
- **Responsibility:** signals a 503 `overloaded` with the optional `retryAfter` seconds.
- **Entry point:** `Overloaded` — `app/Infrastructure/Pixelforge/Exceptions/Overloaded.php`
- **Called by:** PixelforgeClient. **Calls:** — (extends PixelforgeError)
- **Status:** active · **Capability:** CAP-PROVIDER-01
- **Superseded by:** —

### DailyLimit
- **Responsibility:** signals a 429 `daily_limit_exceeded`.
- **Entry point:** `DailyLimit` — `app/Infrastructure/Pixelforge/Exceptions/DailyLimit.php`
- **Called by:** PixelforgeClient. **Calls:** — (extends PixelforgeError)
- **Status:** active · **Capability:** CAP-PROVIDER-01
- **Superseded by:** —

### ContentPolicy
- **Responsibility:** signals a 400 `content_policy_violation`.
- **Entry point:** `ContentPolicy` — `app/Infrastructure/Pixelforge/Exceptions/ContentPolicy.php`
- **Called by:** PixelforgeClient. **Calls:** — (extends PixelforgeError)
- **Status:** active · **Capability:** CAP-PROVIDER-01
- **Superseded by:** —

### Validation
- **Responsibility:** signals a 422 `validation_failed` with the provider `param` and `errors`.
- **Entry point:** `Validation` — `app/Infrastructure/Pixelforge/Exceptions/Validation.php`
- **Called by:** PixelforgeClient. **Calls:** — (extends PixelforgeError)
- **Status:** active · **Capability:** CAP-PROVIDER-01
- **Superseded by:** —

## Billing and Generation (HU2-HU3)

### ImageProvider
- **Responsibility:** gives Application a test seam over the provider (interface in `app/Application`, implemented by PixelforgeClient).
- **Entry point:** `ImageProvider::createGeneration|getGeneration|getPricing` — `app/Application/ImageProvider.php`
- **Called by:** SubmitGeneration, GetPricing. **Calls:** — 
- **Status:** active · **Capability:** CAP-PROVIDER-01 · **Superseded by:** —

### Money / Markup
- **Responsibility:** holds integer nanodollars (`Money`) and applies the 25% markup rounded up (`Markup`).
- **Entry point:** `Money`, `Markup` — `app/Domain/Money/Money.php`, `app/Domain/Money/Markup.php`
- **Called by:** PricingService, RequestGeneration. **Calls:** —
- **Status:** active · **Capability:** CAP-BILLING-01 · **Superseded by:** —

### PricingService
- **Responsibility:** computes the min/max estimate and the actual cost from rates and usage.
- **Entry point:** `PricingService::estimate|actual` — `app/Domain/Pricing/PricingService.php`
- **Called by:** GenerationController, RequestGeneration (HU4 for actual). **Calls:** Money, Markup.
- **Status:** active · **Capability:** CAP-BILLING-01 · **Superseded by:** —

### GenerationStatus / GenerationOptions
- **Responsibility:** orders generation states (`GenerationStatus`) and lists the valid sizes and qualities (`GenerationOptions`).
- **Entry point:** `GenerationStatus::canMoveTo` — `app/Domain/Generation/GenerationStatus.php`; `app/Domain/Generation/GenerationOptions.php`
- **Called by:** SubmitGeneration, RequestGeneration, GenerationController (HU4 transition rule). **Calls:** —
- **Status:** active · **Capability:** CAP-GEN-01 · **Superseded by:** —

### Generation (model)
- **Responsibility:** persists one generation row (UUID id, status, estimate, provider id, rates).
- **Entry point:** `Generation` — `app/Infrastructure/Persistence/Generation.php`
- **Called by:** RequestGeneration, SubmitGeneration. **Calls:** —
- **Status:** active · **Capability:** CAP-GEN-01 · **Superseded by:** —

### GetPricing
- **Responsibility:** returns the provider pricing, cached for 5 minutes.
- **Entry point:** `GetPricing` — `app/Application/GetPricing.php`
- **Called by:** GenerationController. **Calls:** ImageProvider, cache.
- **Status:** active · **Capability:** CAP-BILLING-01 · **Superseded by:** —

### RequestGeneration
- **Responsibility:** creates the queued generation row and dispatches its submit job.
- **Entry point:** `RequestGeneration` — `app/Application/RequestGeneration.php`
- **Called by:** GenerationController::store. **Calls:** GetPricing, PricingService, Generation, SubmitGeneration.
- **Status:** active · **Capability:** CAP-GEN-01 · **Superseded by:** —

### SubmitGeneration (job)
- **Responsibility:** sends one queued generation to Pixelforge idempotently, with its own retry counter.
- **Entry point:** `SubmitGeneration::handle` — `app/Application/SubmitGeneration.php`
- **Called by:** RequestGeneration (dispatch), itself (delayed re-dispatch). **Calls:** ImageProvider, Generation.
- **Status:** active · **Capability:** CAP-GEN-01 · **Superseded by:** —

### GenerationController
- **Responsibility:** serves the Generate page, the estimate and the store endpoints.
- **Entry point:** `GenerationController::create|estimate|store` — `app/Http/Controllers/GenerationController.php` (SRP smell candidate: three actions)
- **Called by:** routes `generate`, `generations.estimate`, `generations.store`. **Calls:** GetPricing, PricingService, RequestGeneration.
- **Status:** active · **Capability:** CAP-GEN-01 · **Superseded by:** —

## Planned (not implemented; no entry point yet)

| Component | Responsibility (one sentence) | Planned location | Capability | Docs |
|---|---|---|---|---|
| Webhook controller + signature verifier | verifies HMAC and stores the event in the inbox | app/Http, app/Infrastructure/Pixelforge | CAP-GEN-02 | A:42, A:78-81 |
| ApplyProviderUpdate (job; P: ApplyGenerationUpdate) | applies one stored event as a transition and charge in one transaction | app/Application | CAP-GEN-02 | A:81, P:79 |
| Stuck-generation poller (scheduled) | polls Pixelforge for generations stuck in a non-final state | schedule, every minute | CAP-GEN-03 | A:82, D #9 |
| ReconcileUsage (bonus) | compares local spend with `/v1/usage` | app/Application | CAP-ADMIN-01 | A:38 |
