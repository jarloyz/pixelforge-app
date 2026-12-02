# Slice 4 — Retry-After error classes   (HU1 · pixelforge · infrastructure · risk: low)

`W` = `/home/jarloyz/estudio/pixelforge-app/web`. TDD: test file first, see it fail. Additive: nothing uses these classes until slice 6. Five files under the low-risk additive merge rule (three new classes, their unit test, one DECISIONS row; no existing behaviour changes).

- **Create/modify:**
  - `W/tests/Unit/Pixelforge/RetryAfterErrorsTest.php` (new) — `extends PHPUnit\Framework\TestCase` (pure PHP, no Laravel app), no `#[Group]`. One data provider yields the three class names. Tests:
    - `test_each_is_a_pixelforge_error_exposing_status_code_and_message` (AC11): built with message `'Slow down.'`, status 429, provider code `'rate_limit_exceeded'`, retryAfter 7 → `instanceof PixelforgeError`, `status` 429, `providerCode` as given, `getMessage()` as given.
    - `test_each_exposes_retry_after_seconds`: `retryAfter` is the int given (7, and 0 stays 0, not null).
    - `test_retry_after_can_be_null`: built with null → `retryAfter` is null.
    - `test_classes_do_not_extend_each_other` (AC7): a `ConcurrencyLimited` is not a `RateLimited`, a `RateLimited` is not a `ConcurrencyLimited`, and `Overloaded` is neither.
  - `W/app/Infrastructure/Pixelforge/Exceptions/RateLimited.php` (new)
  - `W/app/Infrastructure/Pixelforge/Exceptions/ConcurrencyLimited.php` (new)
  - `W/app/Infrastructure/Pixelforge/Exceptions/Overloaded.php` (new)
    - Each: `final class X extends PixelforgeError`, namespace `App\Infrastructure\Pixelforge\Exceptions`, with the same constructor:
      `__construct(string $message, ?int $status, ?string $providerCode, public readonly ?int $retryAfter)`, which calls `parent::__construct($message, $status, $providerCode)`.
    - `retryAfter` = seconds to wait, or null when the provider gave no usable `Retry-After`. One-line class docblock naming the provider code it stands for (`rate_limit_exceeded`, `concurrency_limit_exceeded`, `overloaded`; docs/SPEC.md:65).
  - `/home/jarloyz/estudio/pixelforge-app/DECISIONS.md` (`../DECISIONS.md`) — append row #29 after #28:
    - Decision: Provider errors that carry a wait. Choice: `RateLimited`, `ConcurrencyLimited` and `Overloaded` are three separate final classes with a nullable-int `retryAfter`; `ConcurrencyLimited` is not a `RateLimited`. Why: #14 treats a concurrency limit differently from a rate limit, so one `catch` must never take both.

- **Read before editing:**
  - `W/app/Infrastructure/Pixelforge/Exceptions/PixelforgeError.php` (whole file, from slice 2) — parent constructor and property names.
  - `W/tests/Unit/ExampleTest.php` (3-16) — unit test style.
  - `/home/jarloyz/estudio/pixelforge-app/DECISIONS.md` (last rows) — table format; last row is #28.

- **Test infrastructure:** none. No `Http::fake()`, no config, no database. Run: `cd /home/jarloyz/estudio/pixelforge-app/web && ./vendor/bin/sail test tests/Unit/Pixelforge/RetryAfterErrorsTest.php`.

- **Invariants & edge cases:**
  - Three separate classes with identical bodies, on purpose: no shared parent between `PixelforgeError` and them, no trait, no interface (core_architecture §4.9). HU3's job branches on the class, and `ConcurrencyLimited` must never be caught by a `catch (RateLimited)` (DECISIONS #14).
  - The classes carry data only: no parsing of `Retry-After` here (that rule lives in the client, slice 6), no default value for `retryAfter`, no static factory.
  - `retryAfter` has no default argument: the caller must pass it explicitly, even when null.
  - No `$previous` parameter (D-h).
  - Do not touch `PixelforgeClient.php` or `PixelforgeError.php`. `../DECISIONS.md`: append only.
  - These three files are audited by the guard with slice 6 (they define the contract HU3 consumes).

- **Done when:** the four tests fail first (classes missing) and pass after; the three classes exist with the constructor above; row #29 exists; only the five files above changed.
