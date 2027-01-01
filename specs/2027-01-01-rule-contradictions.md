# Align the interface and indentation rules

Issue: #192

## Goal
One answer to two questions: when to create an interface, and how to indent.

## Scope
- Every service, repository and entity has an interface; `architecture.md` decides, not the simplicity priority.
- PHPCS checks a 2-space indent, like the code and php-cs-fixer.
- PHPCS and php-cs-fixer start again: both still list the folder `src/api/scripts`, which #144 deleted.
- Out of scope: application code, interfaces for existing classes (only `CsrfService` has none), the other PHPCS
  findings, PHPCS in CI.

## Steps
One step: rule texts and lint config only.

## Planned changes
- `ai/rules/simplicity.md`, `CLAUDE.md`: `architecture.md` decides on interfaces
- `ai/rules/architecture.md`: an interface even with one implementation; a container binding except for entities
- `ai/rules/code-style.md`, `CLAUDE.md`: PSR-12 with a 2-space indent; the lint commands run only on the touched files
- `src/api/phpcs.xml`: 2-space indent, no `scripts`
- `src/api/.php-cs-fixer.dist.php`: no `scripts`
- `src/api/composer.json`: `lint:fix` passes the config file, otherwise it fails with more than one path

## Acceptance criteria
- `simplicity.md`, `architecture.md` and `CLAUDE.md` give the same answer about interfaces.
- `composer lint:check` runs and reports no indentation error. The 9 other errors stay.
- `composer lint:fix` runs without a path and with several files (checked with `--dry-run`).

## Tests
None: no application logic changes. The lint config is checked by running both tools.

## Open questions
None.
