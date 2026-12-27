# Doctrine filesystem cache and build-time warm-up

Part of stage 7, sub-step 9 (consumption-gitops spec `2026-12-25-data-services-in-k3s.md`). First of four PRs:
API cache change → migration Job → API on DB user `app` → docs.

## Goal

Doctrine metadata and query caches no longer use Redis. Metadata is warmed into the image at build time, so a mapping
Doctrine cannot load fails the build and the API (and the future migration Job) need no Redis for Doctrine. Redis keeps only
data the code caches explicitly.

## Scope

- Non-dev (`APP_ENV` not `development`):
  - metadata cache = `PhpFilesAdapter` (append-only) in `var/cache/doctrine/metadata` inside the image, outside
    `storage/` (the k8s emptyDir on `storage/` would hide it); read-only at runtime;
  - query cache = `PhpFilesAdapter` in `sys_get_temp_dir()/doctrine-query` (per-pod emptyDir `/tmp`);
  - result cache = in-memory `ArrayAdapter` (not used by the code yet; must never fall back to Redis implicitly).
- Dev: everything in `ArrayAdapter` (no stale metadata locally).
- `serverVersion` `8.4.13` in the DBAL connection, so loading metadata needs no DB connection. It must be updated with
  every MySQL upgrade (image in consumption-gitops `apps/mysql`).
- New command `cache:warmup`: loads all metadata (`getAllMetadata()`); a mapping Doctrine cannot load fails it.
  Strict validation (`SchemaValidator::validateMapping()`) found 19 existing findings, so it waits for issue #151,
  which must be fixed before production (stage 6) and then switches the warm-up to strict validation.
- `Dockerfile.prod` runs the warm-up in the runtime stage as `www-data` and fails if the cache directory is empty.
- Redis: one lazy `\Redis` connection; rate limiter uses namespace `limiter`, the PSR-16 cache namespace `app`.
  Nothing in Redis is cleared on deploy.

Out of scope: the migration Job, the DB user switch, docs (later PRs). No unit tests (wiring and one delegating
command, per `ai/rules/testing.md`).

## Acceptance criteria

- CI Docker build passes, including the warm-up step.
- After deploy the API works (login, data).
- The image contains files in `var/cache/doctrine/metadata`.
- After a one-time Redis restart (drops old Doctrine keys), Redis contains only `limiter:*` keys.

## Planned changes

- `src/api/configs/path_constants.php`: `CACHE_PATH`.
- `src/api/configs/app.php`: replace unused `doctrine.cache_dir` with `metadata_cache_dir` / `query_cache_dir`;
  add `serverVersion`.
- `src/api/configs/container/container_bindings.php`: EntityManager caches; `Redis` binding with namespaced adapters.
- `src/api/app/Command/CacheWarmupCommand.php` + `configs/commands/commands.php`.
- `docker/Dockerfile.prod`: create `var/cache`, run the warm-up.
- `src/api/.gitignore`, `.dockerignore`: ignore `src/api/var/`.
