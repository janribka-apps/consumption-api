# Structured logging in the API

First of three parts: **this API PR** → nginx `real_ip` (own small PR in consumption-gitops) → VictoriaLogs + Alloy
(consumption-gitops, own spec). PR type `feat`, closes #161 (#65 stays open for Sentry).

## Goal and scope

The API writes useful logs without secrets: one JSON object per line to the container output on servers, readable files
in `src/api/storage/logs` locally. The existing `LoggerService` is extended; no new package, no second logger.

Out of scope: gitops changes, `trusted_proxies`, `UserLoginHistory`, `storage/clockwork`, `storage/mail`, log rotation.

## Steps

1. **Config** `logger` in `app.php`, from env. Servers get it from the Kubernetes ConfigMap, local from `.env`.
   - `LOG_LEVEL` (default `info`), `LOG_FORMAT` (`json` | `text`, default `json`).
   - `LOG_FILE`: empty → `php://stderr`; a relative path is resolved from the app root (`src/api`).
2. **LoggerService** (public methods unchanged):
   - Skip entries below `LOG_LEVEL`; an unknown level means `info`. This replaces the `display_error_details` check.
   - JSON: `time` (ISO 8601 with ms), `level`, `message`, `ip`, `context` (nested). Invalid UTF-8 must not lose the entry.
   - Text: `[time] LEVEL: message {context}`; a `trace` in the context is printed on its own lines below.
   - `ip` = `$_SERVER['REMOTE_ADDR']`, on every entry; left out when not set (CLI).
   - Replace emails with `[email]` in the message and all context strings **before** JSON encoding (masking the encoded
     line could break escapes such as `\nuser@…`).
   - Remove the extra `error_log()` call and the `mkdir`.
3. **LoggingErrorHandler** extends Slim's `ErrorHandler` and overrides only `writeToErrorLog()`. The HTTP response stays
   the same.
   - `HttpException` with a code below 500 → `info`: exception class, code, method, path. No trace.
   - Everything else → `error`: also file, line, trace (`getTraceAsString()`) and the chain of previous exceptions
     (class, message, file, line).
   - Decide by the exception, not by `$statusCode` (Slim sets 200 for `OPTIONS`). Log the path without the query string.
4. **Security events** (message = a fixed English sentence, details only in the context; context has `domain` where known and `userUuid`, never the email):

   | Message | Level | Where |
   | --- | --- | --- |
   | `Login failed` (+ `errors`; `userUuid` null for an unknown account) | warning | `AuthService::attemptLogin`: catch `ValidationException` from `verifyUser`, log, rethrow |
   | `Login temporarily restricted after repeated failed attempts` | warning | same place, when `getLoginRestrictedUntil($domain)` changed during `verifyUser` |
   | `Refresh token reused, all sessions of the user in this domain were revoked` | warning | `AuthService::login` and `verifyRefreshToken`, where all tokens are revoked |
   | `Too many requests, request rejected` (+ route name) | warning | `RateLimitMiddleware` |
   | `Password reset requested` (`userUuid` or null) | info | `PasswordResetService::attemptRequest`, one call for both branches |
   | `Password reset completed` | info | `PasswordResetService::attemptReset` |

5. **PHP and FPM:** PHP errors go to stderr in production; no arguments in traces in production and locally; longer FPM
   lines; FPM access log off (nginx already has one, and health checks would fill it).
6. **Local folder and docs.**

## Files to change

- `src/api/configs/app.php` → `logger` section
- `src/api/configs/middleware.php` → set `LoggingErrorHandler` as the default error handler
- `src/api/constants/regexes.php` → email masking regex
- `src/api/app/Service/Implementation/LoggerService.php` → step 2
- `src/api/app/Shared/ErrorHandler/LoggingErrorHandler.php` → new, step 3
- `src/api/app/Service/Implementation/AuthService.php`, `PasswordResetService.php`,
  `src/api/app/Middleware/RateLimitMiddleware.php` → inject `LoggerServiceInterface` as the last parameter, step 4
- `src/api/app/Entity/User/Contract/UserInterface.php`, `Implementation/User.php` →
  `getLoginRestrictedUntil(DomainContextEnum $domain): ?\DateTime`, the counterpart of the existing setter; no migration
- `docker/prod/php-prod.ini` → `error_log = /dev/stderr`, `zend.exception_ignore_args = On`
- `docker/Dockerfile.prod` → drop the `error_log` override in the `cache:warmup` step, `php-prod.ini` sets it now
- `docker/local.ini` → `zend.exception_ignore_args = On`; keep `error_log`
- `docker/prod/fpm-ping.conf` → `[global] log_limit = 65536`; `[www] access.log = /dev/null`
- `src/api/storage/logs/.gitignore` → new, same content as `storage/mail/.gitignore`; `chmod 0777` on the local folder
- `README.md`, section "API Development" → the three variables, both local files, `chmod 0777` after a fresh checkout,
  files are deleted by hand, `LOG_FILE` must stay unset on servers
- `src/api/.env.example` → already edited by the user; agents cannot read or change `.env*`

## Acceptance criteria

- With the default config every application log entry is one valid JSON line on stderr.
- An uncaught exception produces one `error` entry with a trace that has no argument values; a 404 one `info` entry.
- Every event in the table is logged; no passwords, tokens, cookies, request bodies or emails in application log entries.
- Responses and login restriction work as before; both branches of a reset request log exactly once.
- Locally `app.log` is written and git ignores it.
- `composer test:unit`, `composer lint:check` and `composer release:analyze` report no new problems.

PHP's own fatal errors stay plain text and are not masked.

## Tests (10 new; existing setups get the logger mock)

- `test/Unit/Logger/LoggerServiceTest.php` (`php://output` as the file, captured with output buffering; no filesystem):
  JSON entry; text entry with a trace; entry below the level is skipped; emails masked in the message and nested context
  with the JSON still valid.
- `test/Unit/Logger/LoggingErrorHandlerTest.php`: 500 → `error` with trace and previous exception; 404 → `info` without trace.
- `AuthServiceTest`: failed login of an unknown account logs a null UUID and no email; the login restriction is logged when the
  attempt triggers it; token reuse is logged (extend the two existing reuse tests).
- `PasswordResetServiceTest`: a request logs the same event for an existing and an unknown account (two tests).
- `AuthMiddlewaresTest`: extend the existing over-limit test with the rate limit event.

## Manual checks (Docker is not available to agents)

- Local: a failed login and a 404 appear in `app.log`; `php_errors.log` is written on a PHP warning.
- Production image: `php -i` shows `zend.exception_ignore_args => On`; `php-fpm -t` accepts the config.
- After deploy: `kubectl logs deploy/api -c app` shows JSON lines, including one longer than 8 KB in one piece.

## Open questions

None.
