# CLAUDE.md — Consumption API

Project instructions for AI tools. My global rules are in `~/.claude/CLAUDE.md`; the "Test scope of this repo"
section below takes precedence over the global test rules.

## Project

REST API for tracking consumption (electricity, water, gas). PHP 8.4, Slim 4, PHP-DI, Doctrine ORM + Migrations,
MySQL, Redis, Twig + Symfony Mailer, Valitron, PHPUnit. App code is in `src/api` (namespace `JR\Tracker\`),
local environment is Docker Compose in `docker/` ([DOCKER_COMMANDS.md](DOCKER_COMMANDS.md)).

### Commands (run in `src/api`, inside the app container when using Docker)

- `composer test:unit` unit tests; one file: `vendor/bin/phpunit test/Unit/Auth/AuthServiceTest.php`
- `composer lint:check` PHPCS (PSR-12), `composer lint:fix` php-cs-fixer (config: `.php-cs-fixer.dist.php`)
- `composer release:analyze` PHPStan level 5 ([STATIC_ANALYSIS.md](STATIC_ANALYSIS.md))
- Migrations: [MIGRATIONS.md](MIGRATIONS.md). Release and deployment: [CONTRIBUTING.md](CONTRIBUTING.md).

### Default behavior

- When unsure, read existing code (e.g. `AuthController`, `AuthService`, `UserRepository`) and follow it;
  do not invent new patterns.
- Do not duplicate existing logic. Prefer the simpler solution.
- Existing code has some known bad spots (see `ai/rules/code-style.md`); do not copy them and do not clean them
  up unless asked.

## Branches, PRs and labels

- Branch from `main` as `<type>/<short-name>`, with a type prefix: `feat/`, `fix/`, `chore/`, `docs/`, `refactor/`,
  `test/`, `ci/`, `perf/`, `build/`.
- PR title in Conventional Commits: `<type>(<optional scope>): <summary>`, type one of `feat`, `fix`, `docs`, `test`,
  `ci`, `refactor`, `perf`, `chore`, `revert`, `build`; `!` before `:` marks a breaking change. PRs are squash-merged,
  so the title becomes the commit on `main`.
- The PR title also decides the release (semantic-release, [.releaserc.json](.releaserc.json)): `feat` → minor;
  `fix`, `perf`, `refactor`, `build`, `revert`, `chore(deps)` → patch; `!` → major; `docs`, `test`, `ci` and other
  `chore` → no release. Never create tags, releases or a changelog by hand.
- Issue title: a plain sentence that describes the problem or task, without a type or area prefix (the labels carry
  them).
- Every PR and issue gets one `typ:` and one `oblast:` label; set them when you create it
  (`gh pr create --label ...`, `gh issue create --label ...`):
  - `typ:` from the type: `feat`, `perf` → `typ:funkce`; `fix`, `revert` → `typ:chyba`; `refactor`, `chore` →
    `typ:uklid`; `docs`, `test`, `ci`, `build` → `typ:ukol`; `typ:diskuze` only for discussion issues.
  - `oblast:`: `oblast:api`, or `oblast:admin` for admin endpoints.
- [.github/workflows/pr-checks.yml](.github/workflows/pr-checks.yml) checks the title, sets the `typ:` label that
  matches it (and `oblast:api` if no `oblast:` label is set) and fails if a label is missing.

## Test scope of this repo (takes precedence over the global test rules)

- Only unit tests: `src/api/test/Unit/<Feature>/<Subject>Test.php`, PHPUnit, run by `composer test:unit`.
- Collaborators are mocked; no real database, Redis, mail or network.
- There is no QA tester and no e2e suite for the API.

## Coding rules

Rules live in the files below. Read the "always" files before any code change; read the others when you touch
matching files.
`.claude/rules/*.md` are thin files that import these `ai/rules/*.md` and load automatically by path (`paths:`
frontmatter). Edit the rule text in `ai/rules/`, never in `.claude/rules/`.

| Rule file                                                          | Read                    | Covers                                              |
| ------------------------------------------------------------------ | ----------------------- | --------------------------------------------------- |
| [ai/rules/simplicity.md](ai/rules/simplicity.md)                   | always                  | simple vs complex, abstraction, refactoring         |
| [ai/rules/architecture.md](ai/rules/architecture.md)               | always                  | layers, Contract/Implementation, DI, routes         |
| [ai/rules/code-style.md](ai/rules/code-style.md)                   | `src/api/**/*.php`      | formatting, naming, comments, entities, known flaws |
| [ai/rules/errors-validation.md](ai/rules/errors-validation.md)     | `app/RequestValidator/`, `Controller/`, `Service/`, `Middleware/`, `Exception/` | validators, exceptions, error keys |
| [ai/rules/testing.md](ai/rules/testing.md)                         | `src/api/test/**`       | PHPUnit conventions                                 |

If rules conflict, [ai/rules/simplicity.md](ai/rules/simplicity.md) priority order decides logic and structure.
