# Remove the mode that saves emails to files

Issue: #194

## Goal and scope
With `MAILER_DRIVER=log` the API saves emails to files instead of sending them. Nobody uses this mode and it is broken
(wrong namespace in an import). Remove it, so the mailer is always created from `MAILER_DSN`. The `mailer.driver`
setting stays for a planned change of the email sending; until then nothing reads it.

- In scope: the file mailer, its interface, the default of `mailer.driver`.
- Out of scope: sending through SMTP and MailHog, the email classes in `app/Mail`, the `Filesystem` binding,
  `MAILER_DRIVER` in `.env.example` and consumption-gitops.

## Steps
One step: a small removal in one place.

## Planned changes
- `src/api/app/Service/Implementation/MailerService.php`: delete
- `src/api/app/Service/Contract/MailerServiceInterface.php`: delete
- `src/api/configs/container/container_bindings.php`: remove the import of `MailerService` and the `log` branch in the
  `MailerInterface` binding; keep the rest of the binding
- `src/api/configs/app.php`: keep `mailer.driver`, default `smtp` instead of `log`

## Acceptance criteria
- No code or config refers to `MailerService`, `MailerServiceInterface` or the driver `log`.
- The `MailerInterface` binding always uses `mailer.dsn`.
- `mailer.driver` is `smtp` when `MAILER_DRIVER` is not set.
- Unit tests and PHPStan pass.
- Manual: a registration email arrives in MailHog.

## Tests
None: only unused code is removed, and the binding only creates third-party classes.

## Open questions
None.
