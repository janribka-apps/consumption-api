# Consolidate AI instructions into CLAUDE.md

## Goal
One project instruction file. My generic rules now live in the global `~/.claude/CLAUDE.md`, so the repo keeps only
project-specific content, in `CLAUDE.md`.

## Scope
- Move the content of `AGENTS.md` (project, stack, commands, default behaviour, test scope, rules table) into
  `CLAUDE.md`; drop the notes about the parent `repos/CLAUDE.md`; delete `AGENTS.md`.
- Out of scope: older specs that mention `AGENTS.md` (historical records, unchanged).

## Acceptance criteria
- `AGENTS.md` no longer exists.
- `CLAUDE.md` holds the project, stack, commands, default behaviour, test scope and rules table, and no reference
  to `repos/CLAUDE.md` or `../qa/`.
- Every link in `CLAUDE.md` resolves; no file outside `specs/` references `AGENTS.md`.

## Planned changes
- `CLAUDE.md`: replaced with the content of `AGENTS.md`, plus the note on `.claude/rules` thin imports.
- `ai/rules/testing.md`: point to `CLAUDE.md` instead of `AGENTS.md`.
- Delete `AGENTS.md`.
