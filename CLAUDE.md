# pixelforge-app: instructions for the agent

Take-home assessment for **PromptEdit (Senior Product Engineer)**. Read these before doing anything:

1. [docs/SPEC.md](docs/SPEC.md): the assessment and the Pixelforge API, copied on 30-nov-2026.
2. [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md): layers, event model, transition rule, tests.
3. [docs/PLAN.md](docs/PLAN.md): the money maths, the stories (HU1–HU8) and the manual test table. It's written in Spanish.
4. [DECISIONS.md](DECISIONS.md): update it whenever a choice is made.

## Rules

- **The author must understand every line.**
  - The interview asks them to walk through this code and extend it live.
  - Prefer plain, explicit code over clever abstractions. Use no package that isn't justified in DECISIONS.md.
  - Small diffs, one story slice at a time; the author reviews each diff.
- **TDD:** write a failing test first. Money and state transitions must be unit-tested. Every provider misbehaviour gets a feature test with `Http::fake()`.
- **Money:** integer nanodollars only. Never use `float` for money, rates or tokens × rates.
- **Idempotency:** event ids are unique, the `Idempotency-Key` is the local UUID, a charge is unique per generation, and final states never change.
- **Correctness over polish.** The required part comes first (HU1–HU6); the bonus stories (HU7–HU8) are only for when everything else passes.
- **No PHP on the host.** Run PHP, Composer and Artisan through Docker (Sail or the project's compose file).
- **Before choosing a stack:**
  - Present Jetstream (Inertia) vs the Laravel 12 Vue starter kit (DECISIONS.md #0) with pros and cons, and wait for the author's choice.
  - The repository is a monorepo (DECISIONS.md #13): scaffold the Laravel app into `web/`. Don't delete `docs/`, `CLAUDE.md` or `DECISIONS.md`.
- **Public repository:** this repo will be public.
  - Never commit `.env`, API keys or `whsec_` secrets.
  - Leave out server hostnames and details about the author's other projects or infrastructure.
  - Leave the author's personal email and phone out of the code and README.
- **Git:** the author runs `git init` and decides when to commit. Don't push.

## MAS-Flow

@.claude/MASFLOW.md
