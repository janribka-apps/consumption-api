# Migrations

Doctrine migrations in `src/api/migrations` run automatically on deploy: the migrate Job (Argo CD PreSync hook in
consumption-gitops, `apps/api/base/migrate-job.yaml`) runs `migrations:migrate` with the **new** image while the
**old** API is still serving traffic, after a premigrate backup. Migrations are non-transactional (MySQL DDL), and a
failed Job is never retried automatically. Commands: `MIGRATIONS.md`.

## Forward-only

- Never run `down()` in a deployed environment, and never edit or delete a migration that has been merged.
- Every new migration has a `down()` that only calls `$this->throwIrreversibleMigrationException();`. No generated
  reverse SQL.
- To undo a change, write a new forward migration.
- Generate migrations with `php tracker migrations:diff` and keep Doctrine's generated format (4-space indent,
  `isTransactional(): false`); the folder is not linted, and `code-style.md` formatting does not apply to it.

## Expand / contract

The old API must keep working against the migrated schema, because the migration runs before the rollout and a
rollback keeps the new schema.

- Breaking changes (rename, drop, type change, new `NOT NULL` without default) are split over several releases:
  1. **expand:** add the new column or table (nullable or with a default); the code writes both and reads the old one;
  2. backfill the data (a separate migration or a command);
  3. switch the code to read the new one;
  4. **contract:** drop the old column or table in a later release, once no deployed version uses it.
- Never drop or destroy data in the same release as the code that stops using it.
- Keep each migration small and one logical step: if it fails halfway, the DB is left partly migrated.
- Long migrations (large tables) need a higher `activeDeadlineSeconds` on the Job before they are deployed.

## Rollback

- Rollback = deploy an older release with the Deploy workflow, which sets the API image tag in consumption-gitops
  (procedure: consumption-gitops `docs/DATABASE.md` section 9.10). There are no down migrations.
- Roll back only to API `v0.5.0` or later (the Deploy workflow refuses older versions): older versions don't log
  structured JSON and could write passwords into error output, which Alloy ships to VictoriaLogs.
- An older image doesn't see newer migrations as pending, so the Job does nothing on rollback.

## Code review

Check every new migration for: `down()` throwing the irreversible exception, an expand/contract split for breaking
changes, no data loss in the same release, and compatibility of the previous API version with the new schema.
