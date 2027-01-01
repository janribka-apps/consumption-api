# CLAUDE.md — Consumption API

Project instructions for AI tools. My global rules are in `~/.claude/CLAUDE.md`; the "Test scope of this repo"
section below takes precedence over the global test rules.

## Project

REST API for tracking consumption (electricity, water, gas). PHP 8.4, Slim 4, PHP-DI, Doctrine ORM + Migrations,
MySQL, Redis, Twig + Symfony Mailer, Valitron, PHPUnit. App code is in `src/api` (namespace `JR\Tracker\`),
local environment is Docker Compose in `docker/` ([DOCKER_COMMANDS.md](DOCKER_COMMANDS.md)).

### Commands (run in `src/api`, inside the app container when using Docker)

- `composer test:unit` unit tests; one file: `vendor/bin/phpunit test/Unit/Auth/AuthServiceTest.php`
- `composer lint:check` PHPCS (PSR-12 with a 2-space indent), `composer lint:fix` php-cs-fixer
  (config: `.php-cs-fixer.dist.php`)
- `composer release:analyze` PHPStan level 5 ([STATIC_ANALYSIS.md](STATIC_ANALYSIS.md))
- Migrations: [MIGRATIONS.md](MIGRATIONS.md). Release and deployment: [CONTRIBUTING.md](CONTRIBUTING.md).

### Default behavior

- When unsure, read existing code (e.g. `AuthController`, `AuthService`, `UserRepository`) and follow it;
  do not invent new patterns.
- Do not duplicate existing logic. Prefer the simpler solution.
- Existing code has some known bad spots (see `ai/rules/code-style.md`); do not copy them and do not clean them
  up unless asked.

## Branches, PRs and labels

Branch prefixes, PR and issue titles and the `typ:` labels follow my global rules (`~/.claude/CLAUDE.md`, section
"Branches, PRs, issues and labels"). If they are not loaded (another machine), read them from
`gh api repos/janribka-apps/claude-config/contents/CLAUDE.md -H "Accept: application/vnd.github.raw"`. This repo adds:

- `oblast:` labels: `oblast:api` (default), `oblast:admin` for admin endpoints.
- [.github/workflows/pr-title-labels.yml](.github/workflows/pr-title-labels.yml) calls the shared check
  `janribka-apps/.github/.github/workflows/pr-title-labels.yml@v1` (required check `pr / PR title + labels`): it checks
  the PR title, sets the `typ:` label that matches it (and `oblast:api` if no `oblast:` label is set) and fails if a
  label is missing.
- [.github/workflows/issue-closed-label.yml](.github/workflows/issue-closed-label.yml) calls the shared workflow
  `issue-closed-label.yml@v2` from the same repo: it sets `stav:hotovo` on an issue closed as completed and removes its
  other `stav:` labels. The project status is not changed.
- The PR title also decides the release (semantic-release, [.releaserc.json](.releaserc.json)): `feat` → minor;
  `fix`, `perf`, `refactor`, `build`, `revert`, `chore(deps)` → patch; `!` → major; `docs`, `test`, `ci` and other
  `chore` → no release. Never create tags, releases or a changelog by hand.

## Test scope of this repo (takes precedence over the global test rules)

- Only unit tests: `src/api/test/Unit/<Feature>/<Subject>Test.php`, PHPUnit, run by `composer test:unit`.
- Collaborators are mocked; no real database, Redis, mail or network.
- The only exception is the CI step in `Docker Build Test` that runs all migrations on an empty MySQL and compares the
  result with the entities. It is not a PHPUnit test; do not add database tests to the `Unit` suite.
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
| [ai/rules/migrations.md](ai/rules/migrations.md)                   | `src/api/migrations/**`, `app/Entity/` | forward-only, expand/contract, rollback |

If rules conflict, [ai/rules/simplicity.md](ai/rules/simplicity.md) priority order decides logic and structure.
Exception: [ai/rules/architecture.md](ai/rules/architecture.md) decides that every service, repository and entity has an
interface.
