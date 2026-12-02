# Slice 1 — Pixelforge config and env template   (HU1 · pixelforge · config · risk: high)

`W` = `/home/jarloyz/estudio/pixelforge-app/web`. TDD: write the test file first and see it fail.

- **Create/modify:**
  - `W/tests/Feature/Pixelforge/PixelforgeConfigTest.php` (new) — `class PixelforgeConfigTest extends Tests\TestCase` (no `#[Group]` attribute). Tests:
    - `test_config_reads_the_three_env_variables` (AC1): with the three variables set to fake values, the `pixelforge` entry returned by the config file has `key`, `webhook_secret`, `base_url` equal to them.
    - `test_base_url_defaults_to_the_public_url_when_unset` (AC2): with `PIXELFORGE_BASE_URL` absent from every env source, `base_url` is exactly `https://pixelforge.promptedit.dev/v1`.
    - `test_env_example_lists_the_three_names_without_secrets` (AC1, D-f): `base_path('.env.example')` contains the exact lines `PIXELFORGE_API_KEY=`, `PIXELFORGE_WEBHOOK_SECRET=` (nothing after `=`) and `PIXELFORGE_BASE_URL=https://pixelforge.promptedit.dev/v1` (match whole lines, e.g. multiline regex anchors).
  - `W/config/services.php` (modify) — add the entry `'pixelforge' => ['key' => env('PIXELFORGE_API_KEY'), 'webhook_secret' => env('PIXELFORGE_WEBHOOK_SECRET'), 'base_url' => env('PIXELFORGE_BASE_URL', 'https://pixelforge.promptedit.dev/v1')]` after the existing entries. Nothing else changes.
  - `W/.env.example` (modify) — one new group (blank line before it, no section header, like the other groups) with the three lines asserted above.
  - `/home/jarloyz/estudio/pixelforge-app/DECISIONS.md` (`../DECISIONS.md`, modify) — append rows #19 and #20 after row #18, same four columns:
    - **#19** — wording approved by the Human; copy the three cells verbatim:
      - Decision: Database
      - Choice: PostgreSQL 18 (Sail `pgsql` service), also for the test suite
      - Why: The no-double-charge rule depends on a unique constraint, insert-or-ignore and a row lock inside one transaction; running the tests on the same engine as production means those behave the same in both
    - **#20** Decision: Pixelforge configuration. Choice: `services.pixelforge` with `key` (`PIXELFORGE_API_KEY`), `webhook_secret` (`PIXELFORGE_WEBHOOK_SECRET`) and `base_url` (`PIXELFORGE_BASE_URL`, default = the public URL of the docs); `.env.example` lists key and secret empty and the base URL filled in. Why: secrets only in `.env`; one key per environment; an empty `PIXELFORGE_BASE_URL=` copied by `composer setup` would override the config default with an empty string.

- **Read before editing:**
  - `W/config/services.php` (17-38) — existing entries; `:28` shows `env()` with a default; array closes at 38.
  - `W/.env.example` (1-66) — grouping style; `:59-63` empty-value placeholders. This is the tracked template; never open `W/.env`.
  - `W/tests/Feature/DashboardTest.php` (3-26) — class and method naming style.
  - `/home/jarloyz/estudio/pixelforge-app/DECISIONS.md` (5-25) — table format; last row is #18.
  - `W/vendor/laravel/framework/src/Illuminate/Support/Env.php` — confirm how `env()` reads (not verified by the architect: expected `$_SERVER`, `$_ENV` and `getenv()`).

- **Test infrastructure:**
  - Config is built at boot from whatever `.env` the developer has, so the two config tests must not assert on `config()` as booted. They set or clear the variables in-process and then evaluate the file again: `$services = require config_path('services.php');` and assert on `$services['pixelforge']`.
  - "Set" = write the fake value to every source `env()` reads; "unset" = remove it from every one of them (`$_ENV`, `$_SERVER`, `putenv('NAME')`). Save the original values in `setUp()` and restore them in `tearDown()` so no other test sees the change. Keep this as two small private helpers in the test class; no trait, no base-class change.
  - Fake values only, e.g. `test-pixelforge-key`, `test-webhook-secret`, `https://pixelforge.test/v1`. Never a string starting with `whsec_` and never a real key.
  - Run: `cd /home/jarloyz/estudio/pixelforge-app/web && ./vendor/bin/sail test tests/Feature/Pixelforge/PixelforgeConfigTest.php`.

- **Invariants & edge cases:**
  - Secret-safe assertions (security RC5): a failing `assertSame` / `assertEquals` would print the developer's real key. Compare `key`, `webhook_secret` and `base_url` only with `assertTrue($actual === $expected, '<fixed text naming the field>')`. No dump of an env or config value, and none inside an assertion message.
  - Do not add `PIXELFORGE_*` entries to `W/phpunit.xml` and do not touch `W/tests/TestCase.php`.
  - The default URL appears in exactly two tracked places: the `env()` default and `.env.example`. No other file hard-codes it (tests may repeat it as an expected value).
  - If `Env.php` shows the re-require approach cannot observe in-process changes, stop and report the deviation with what you found; do not replace the tests with assertions on the booted `config()`.
  - `../DECISIONS.md`: append only; do not reword rows #0-#18.

- **Done when:** the three tests fail before the config/template edit and pass after it; `services.pixelforge` exists with the three keys; `.env.example` has the three lines; DECISIONS.md has rows #19 and #20; `git status` shows only the four files above.
