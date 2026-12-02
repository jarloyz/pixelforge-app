# Slice 5 — Request error classes   (HU1 · pixelforge · infrastructure · risk: low)

`W` = `/home/jarloyz/estudio/pixelforge-app/web`. TDD: test file first, see it fail. Additive: nothing uses these classes until slice 6. Five files under the low-risk additive merge rule (three new classes, their unit test, one DECISIONS row; no existing behaviour changes).

- **Create/modify:**
  - `W/tests/Unit/Pixelforge/RequestErrorsTest.php` (new) — `extends PHPUnit\Framework\TestCase` (pure PHP, no Laravel app), no `#[Group]`. Tests:
    - `test_each_is_a_pixelforge_error_exposing_status_code_and_message` (AC11): for `DailyLimit` (429, `daily_limit_exceeded`), `ContentPolicy` (400, `content_policy_violation`) and `Validation` (422, `validation_failed`) → `instanceof PixelforgeError`, with `status`, `providerCode` and `getMessage()` as given.
    - `test_validation_exposes_param_and_errors` (AC10): built with param `'size'` and errors `['size' => ['The size must be one of: 1024x1024, 1536x1024, 1024x1536.']]` → both are exposed identical (`assertSame`).
    - `test_validation_accepts_null_param_and_empty_errors` (D-a): built with null and `[]` → `param` is null, `errors` is `[]`.
    - `test_classes_do_not_extend_each_other`: none of the three is an instance of another.
  - `W/app/Infrastructure/Pixelforge/Exceptions/DailyLimit.php` (new) — `final class DailyLimit extends PixelforgeError`, empty body (inherits the parent constructor). Stands for `daily_limit_exceeded`.
  - `W/app/Infrastructure/Pixelforge/Exceptions/ContentPolicy.php` (new) — `final class ContentPolicy extends PixelforgeError`, empty body. Stands for `content_policy_violation`.
  - `W/app/Infrastructure/Pixelforge/Exceptions/Validation.php` (new) — `final class Validation extends PixelforgeError`. Stands for `validation_failed`. Constructor:
    `__construct(string $message, ?int $status, ?string $providerCode, public readonly ?string $param, public readonly array $errors)`, which calls `parent::__construct($message, $status, $providerCode)`. Docblock `@param array<mixed> $errors` (PHPStan level 7 needs the value type).
  - All three in namespace `App\Infrastructure\Pixelforge\Exceptions`, each with a one-line class docblock naming its provider code (docs/SPEC.md:65).
  - `/home/jarloyz/estudio/pixelforge-app/DECISIONS.md` (`../DECISIONS.md`) — append row #30 after #29:
    - Decision: Provider errors about the request itself. Choice: `Validation` exposes the provider's `param` (nullable string) and `errors` (array) exactly as given; `DailyLimit` and `ContentPolicy` add no field, and `DailyLimit` has no `retryAfter`. Why: the form can point at the field that failed; the docs give no `Retry-After` for the daily limit, so there is nothing to wait for.

- **Read before editing:**
  - `W/app/Infrastructure/Pixelforge/Exceptions/PixelforgeError.php` (whole file, from slice 2) — parent constructor and property names.
  - `W/tests/Unit/ExampleTest.php` (3-16) — unit test style.
  - `/home/jarloyz/estudio/pixelforge-app/docs/SPEC.md` (55-65) — shape of `param` (first invalid parameter name) and `errors` (parameter name → list of messages).
  - `/home/jarloyz/estudio/pixelforge-app/DECISIONS.md` (last rows) — table format; last row is #29.

- **Test infrastructure:** none. No `Http::fake()`, no config, no database. Run: `cd /home/jarloyz/estudio/pixelforge-app/web && ./vendor/bin/sail test tests/Unit/Pixelforge/RequestErrorsTest.php`.

- **Invariants & edge cases:**
  - `Validation` stores what it is given: it does not validate, normalise, truncate or flatten `errors`, and has no default arguments for `param` / `errors`. Turning a missing or wrongly typed body field into null / `[]` is the client's job (slice 6, D-a), not the exception's.
  - `DailyLimit` has no `retryAfter`: the docs state no `Retry-After` for `daily_limit_exceeded` (docs/SPEC.md:65), and HU3 fails the generation on it instead of waiting.
  - No shared parent other than `PixelforgeError`, no trait, no interface, no static factory (core_architecture §4.9). No `$previous` parameter (D-h).
  - Do not touch `PixelforgeClient.php`, `PixelforgeError.php` or the slice 4 files. `../DECISIONS.md`: append only.
  - These three files are audited by the guard with slice 6 (they define the contract HU3 consumes).

- **Done when:** the four tests fail first (classes missing) and pass after; the three classes exist as specified; row #30 exists; only the five files above changed.
