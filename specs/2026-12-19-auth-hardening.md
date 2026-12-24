# Auth hardening and test coverage

Branch `fix/auth-hardening`. Root: `src/api` (paths below are relative to it).

## Goal and scope
Fix the auth bugs found in review and add unit tests for login, refresh/logout, registration-adjacent email
verification, password reset, tokens, validators and auth middlewares. Out of scope: repository queries
(lockout window in `checkAndRestrictLogin`), real cookies/sessions/CSRF/Redis/mail (covered by the manual checklist
in the review), password-reset-request timing, unused `VerifyEmailMiddleware`.

## Steps / files to change
1. `app/Service/Implementation/TokenService.php` → `verifyJWT`: on malformed header or invalid token return
   `$this->responseFactory->createResponse(401|403)` without calling `$handler->handle()`.
2. `app/Strategy/Implementation/WebAuthStrategy.php` and `AdminAuthStrategy.php` → `verifyUser`, no account
   enumeration. New order:
   - unknown user: `password_verify($password, self::DUMMY_PASSWORD_HASH)` (private const, bcrypt cost 12, same
     cost as `HashService`), then 401 `invalidCredentials`;
   - always run `password_verify` before any other check;
   - login restricted (`get{Web|Admin}LoginRestrictedUntil` in the future): 401 `invalidCredentials`, whatever the
     password (no oracle during lockout, see Decisions);
   - wrong password: log the failed attempt + `checkAndRestrictLogin`, 401 `invalidCredentials` (unchanged);
   - only after a correct password: disabled 423, unverified email 422, missing role 422 (unchanged).
3. `app/Service/Implementation/AuthService.php`
   - `refreshToken`: when `decodeToken` returns null, delete the row and throw 403 `['forbidden' => ['invalidToken']]`.
   - `verifyRefreshToken` reuse branch: delete tokens only if `getByEmail` found a user; always throw 403 `noUser`.
4. `app/Service/Implementation/PasswordResetService.php`
   - `attemptReset`: user not found → `VerificationException(['tokenError' => ['invalidToken']], 404)`.
   - `resetPassword`: after the update revoke all refresh tokens: `deleteRefreshTokes($uuid, WEB)` and `(…, ADMIN)`.
5. `app/Service/Implementation/VerifyEmailService.php` → `verifyEmail`: user not found → same 404 `invalidToken`,
   checked before the token is deleted.

No new error keys, no API shape change; only *when* 429/423 appear on login changes (frontend keeps its keys).

## Tests (PHPUnit, `test/Unit/Auth/`, style of `PasswordResetServiceTest`) — 41 methods
- `WebAuthStrategyTest` (new, 9): unknown user 401 (no log); wrong password 401 + log + restrict; restricted + correct
  password 401; restricted + wrong password 401; disabled + wrong password 401; disabled + correct password 423;
  unverified 422; missing EDITOR role 422 + log; valid user passes.
- `AdminAuthStrategyTest` (new, 3): restricted via admin field 401; EDITOR without ADMIN role 422; valid admin passes.
- `AuthServiceTest` (extend, 7): login with stale cookie not in DB → `deleteRefreshTokes`; with cookie in DB →
  `never()`; refresh with missing row + valid JWT → `deleteRefreshTokes` + 403 `noUser`; same but user deleted →
  403 `noUser`, no delete; row exists but JWT undecodable → `deleteRefreshToken` + 403 `invalidToken`; logout without
  cookie → `noCookie`; logout with unknown token → cookie deleted, session destroyed, 403 `noUser`.
- `PasswordResetServiceTest` (extend, 3 + 1 changed): existing success test also expects both `deleteRefreshTokes`
  calls; user deleted → 404, no update; `createLink` updates an existing token; creates a new one (link = base URL
  without trailing slash + callback + token).
- `VerifyEmailServiceTest` (extend, 6): `attemptVerify` success (token deleted, verified, updated); invalid 404;
  expired 410; user deleted 404 + no delete; `createLink` update vs create.
- `TokenServiceTest` (new, 5, real `firebase/php-jwt`): refresh token round trip; `decodeToken` null for wrong key
  and expired token; `verifyJWT` missing header 401, invalid token 403, both with handler `never()`; valid token
  passes `uuid`/`roles` attributes to the handler.
- `AuthRequestValidatorsTest` (new, 5): login required fields; reset password rules (one weak password → its keys);
  reset mismatch; request-reset and resend-verification missing email → `required` (they have no other rule).
- `AuthMiddlewaresTest` (new, 4): `AuthMiddleware` no cookie 204 + handler `never()`, cookie → handler;
  `RateLimitMiddleware` over limit 429 `tooManyRequests` + handler `never()`, under limit → handler (real
  `RateLimiterFactory` with `InMemoryStorage`, it is `final`).

## Acceptance criteria
- Each fix in steps 1–5 has a test that fails without it.
- `composer test:unit`, `composer lint:check`, `composer release:analyze` green (in the app container or CI).
- No existing test weakened; no new package.

## Decisions
- Login during lockout answers 401 `invalidCredentials` (user does not see "locked"), not 429, which would reveal
  correct passwords or existing accounts. Approved.
- Issue: #131.
