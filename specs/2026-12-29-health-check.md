# Health check and time limits

PR type `feat`, branch `feat/health-check`, closes #66. The Kubernetes checks are a separate PR
(janribka-apps/consumption-gitops#60), the alert is janribka-apps/consumption-gitops#52.

## Goal and scope

Monitoring can ask the API whether it really works, and a database or Redis that can't be reached doesn't block all PHP
workers.
Today PHP waits 60 s for a connection to a server that doesn't respond, and five such requests block the whole API.

Out of scope: metrics, Kubernetes probes (they must not use this endpoint), a read limit for database queries
(migrations may run long). Accepted: a frozen MySQL that still accepts connections holds a worker until the 60 s limit
(step 4). `/api/health` then ends as `504` from nginx without a log entry, which monitoring also sees as a failure.

## Steps

1. **Endpoint** `GET /api/health`, public. Must be under `/api`, the ingress sends nothing else to the API.
   - `200` `{"status":"ok"}`, or `503` `{"status":"unavailable"}`. Never says which part failed.
   - No `RateLimitMiddleware`: it needs Redis itself, so the answer would be `500`.
2. **HealthService** `isHealthy(): bool`: runs `SELECT 1` and a Redis ping. Both always run, so the log shows every
   broken part. Each failure (`\Throwable`) is logged as error `Health check failed` with the context `component`
   (`database` | `redis`), `exception` (class) and `reason` (message). Success is not logged. A false answer without an
   exception is a failure too, with the reason `Unexpected answer`.
   - The Redis ping is passed in as a closure from the container. An injected `Redis` would connect while the service is
     being built, so a Redis outage would end as `500`. It also lets the tests run without the Redis extension.
   - `SELECT 1` stays in the service: it reads no data, a repository would only add files.
3. **Connection limits**, for the whole API, fixed in `app.php` (no new env variables):
   - database: 2 s to connect (`PDO::ATTR_TIMEOUT`; limits only connecting, not running queries)
   - Redis: 2 s to connect and 2 s to wait for an answer
4. **PHP request limit** `request_terminate_timeout = 60s`, the same time nginx waits. Applies only to PHP-FPM, not to
   the migrations or other commands.

## Files to change (`src/api/` unless stated otherwise)

- `app/Service/Contract/HealthServiceInterface.php`, `app/Service/Implementation/HealthService.php` → new
- `app/Controller/HealthController.php` → new, method `check`; outside `Web/` and `Admin/`, it belongs to neither
- `configs/routes/web.php` → route `/health` in the `/api` group, without a name (only the rate limit uses names)
- `configs/container/container_bindings.php` → `HealthServiceInterface` binding in `#region Services`; limits in the
  `Redis` binding
- `configs/app.php` → `driverOptions` in `doctrine.connection`, `timeout` in `redis`
- `docker/prod/fpm-ping.conf` (repo root) → `request_terminate_timeout`, with a short comment why
- `test/Unit/Health/HealthServiceTest.php` → new

## Acceptance criteria

- Everything runs: `200`. MySQL or Redis stopped: `503` within about 5 s, one log entry per broken part, no detail in
  the response.
- A query longer than 2 s still finishes (`SELECT SLEEP(3)`).
- Sign-in and migrations work as before. Unit tests, PHPStan and PHPCS on the touched files pass.
- `php-fpm -t` in the server image passes.

## Tests

`HealthServiceTest`, collaborators mocked:
1. both parts work → `true`, nothing logged
2. the database fails → `false`, logs `database`, Redis is still checked
3. Redis fails → `false`, logs `redis`
4. Redis answers `false` without an exception → `false`, logs `redis` with `Unexpected answer`

No test for the controller, route and configuration (out of the repo's test scope). Checked by hand: stopping MySQL and
Redis locally.

## Open questions

None.
