# AGENTS.md — Consumption API

All project instructions for AI tools (Claude Code, Codex, Cursor, ...). This file is the single source of truth;
tool-specific files only point here. Global rules (communication, git workflow, safety, specs) come from the parent
`repos/CLAUDE.md`; they are not repeated here. The "Test scope of this repo" section below takes precedence over
the global test rules.

## Project

REST API for tracking consumption (electricity, water, gas). PHP 8.4, Slim 4, PHP-DI, Doctrine ORM + Migrations,
MySQL, Redis, Twig + Symfony Mailer, Valitron, PHPUnit. App code is in `src/api` (namespace `JR\Tracker\`),
local environment is Docker Compose in `docker/` ([DOCKER_COMMANDS.md](DOCKER_COMMANDS.md)).

### Commands (run in `src/api`, inside the app container when using Docker)

- `composer test:unit` unit tests; one file: `vendor/bin/phpunit test/Unit/Auth/AuthServiceTest.php`
- `composer lint:check` PHPCS (PSR-12), `composer lint:fix` php-cs-fixer (config: `.php-cs-fixer.dist.php`)
- `composer release:analyze` PHPStan level 5 ([STATIC_ANALYSIS.md](STATIC_ANALYSIS.md))
- Migrations: [MIGRATIONS.md](MIGRATIONS.md). Release and branches: [CONTRIBUTING.md](CONTRIBUTING.md).

### Default behavior

- When unsure, read existing code (e.g. `AuthController`, `AuthService`, `UserRepository`) and follow it;
  do not invent new patterns.
- Do not duplicate existing logic. Prefer the simpler solution.
- Existing code has some known bad spots (see `ai/rules/code-style.md`); do not copy them and do not clean them
  up unless asked.

## Test scope of this repo (takes precedence over the global test rules)

- Only unit tests: `src/api/test/Unit/<Feature>/<Subject>Test.php`, PHPUnit, run by `composer test:unit`.
- Collaborators are mocked; no real database, Redis, mail or network.
- There is no QA tester and no e2e suite for the API: do not write `../qa/` scenario files.

## Coding rules

Rules live in the files below. Read the "always" files before any code change; read the others when you touch
matching files.

| Rule file                                                          | Read                    | Covers                                              |
| ------------------------------------------------------------------ | ----------------------- | --------------------------------------------------- |
| [ai/rules/simplicity.md](ai/rules/simplicity.md)                   | always                  | simple vs complex, abstraction, refactoring         |
| [ai/rules/architecture.md](ai/rules/architecture.md)               | always                  | layers, Contract/Implementation, DI, routes         |
| [ai/rules/code-style.md](ai/rules/code-style.md)                   | `src/api/**/*.php`      | formatting, naming, comments, entities, known flaws |
| [ai/rules/errors-validation.md](ai/rules/errors-validation.md)     | `app/RequestValidator/`, `Controller/`, `Service/`, `Middleware/`, `Exception/` | validators, exceptions, error keys |
| [ai/rules/testing.md](ai/rules/testing.md)                         | `src/api/test/**`       | PHPUnit conventions                                 |

If rules conflict, [ai/rules/simplicity.md](ai/rules/simplicity.md) priority order decides logic and structure.
