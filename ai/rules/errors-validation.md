# Errors and validation

## Request validators

- One class per request in `app/RequestValidator/<Area>/<Action>RequestValidator.php`, implementing
  `RequestValidatorInterface` (`validate(array $data): array`, returns the validated data).
- Used only through `RequestValidatorFactoryInterface::make(X::class)->validate($request->getParsedBody() ?? [])`
  in the controller. Validators are autowired, so they may inject services (e.g. `EntityManagerServiceInterface`
  for a uniqueness check, as `RegisterUserRequestValidator` does).
- Valitron: `$v = new Validator($data)`, then `$v->rule('<rule>', '<field>')->message('<errorKey>')`.
  Order: required fields first, then per-field rules wrapped in `if (!empty($data['field']))`, finally
  `if (!$v->validate()) { throw new ValidationException(['validationError' => [$v->errors()]], HttpStatusCode::BAD_REQUEST->value); }`.
- Regexes are constants in `constants/regexes.php` (`EMAIL_END_REGEX`); add new ones there, not inline.

## Exceptions

- `ValidationException(array $errors, int $code)` for invalid input and for request/auth failures that the
  frontend maps by key (no cookie, no user, forbidden). `VerificationException(array $errors, int $code)` for
  token/link checks (`invalidToken` → 404, `expiredToken` → 410).
- Both carry `public readonly array $errors` shaped `['<group>' => ['<errorKey>', ...]]`, for example
  `['forbidden' => ['noUser']]`, `['tokenError' => ['expiredToken']]`, `['general' => ['registrationFailed']]`.
- The status is always an `HttpStatusCode` case: `HttpStatusCode::FORBIDDEN->value`, never a number. Add a missing
  case to the enum instead of using a literal.
- The `*ExceptionMiddleware` classes turn them into a JSON response with `$ex->errors` as the body. Do not catch
  these exceptions in controllers or build the error JSON by hand. Note: for XHR requests
  `ValidationExceptionMiddleware` answers 422 whatever the code; `VerificationException` keeps its own code.
- Throw from the service or validator where the problem is detected; do not return error arrays or `null`
  "to be checked by the controller".

## Error keys

- Keys are stable identifiers translated by the frontend (`consumption-web` locales): camelCase, dotted by field
  (`password.tooShort`, `email.invalid`), generic ones under `general`.
- Never put user-facing sentences, Czech or English, into `$errors`. Do not rename an existing key: the frontend
  depends on it; adding a key means the frontend needs a translation.
- Do not reveal whether an account exists (see `registrationFailed`, the dummy-call branch in
  `PasswordResetService::attemptRequest`): keep responses and timing the same for both cases.
- Never log or return passwords, tokens, refresh tokens or full cookie values.
