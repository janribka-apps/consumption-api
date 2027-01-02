# Choose how emails are sent and log the result

Issue: #198. Needed for janribka-apps/consumption-gitops#135 (Postfix on dev).

## Goal

Configuration decides whether emails go straight to the mail server or to Postfix, and the log shows what happened to
every email.

## Scope

Only the sending itself. Resending, links, tokens, templates and API responses don't change.

## Decisions

- One address for both drivers: `MAILER_DSN`. `MAILER_DRIVER` says what is behind it: `smtp` (default) a mail server,
  `postfix` our Postfix. Both use SMTP, so the driver alone doesn't change where emails go: a switch changes both values.
- An unknown driver is an error, not a silent fallback that would hide a typo.
- A new `EmailService` renders, sends and logs every email. The classes in `app/Mail` only build their message (subject,
  template, link) and call it, so a new email type needs no sending or logging code. Only two emails use it so far, but
  more will come, and the log messages must stay the same everywhere (the alert in consumption-gitops searches for them).
- The service uses Symfony's `TransportInterface` instead of `MailerInterface`: only it returns the ID from the
  server's answer (the Postfix queue ID). Without a message bus, `Mailer` only calls the transport, so sending stays
  the same.
- A refused email is logged and the exception is thrown again, so the user gets the same response as today.

## Planned changes (one step, one PR: `feat: choose how emails are sent and log the result`)

All paths except the README are in `src/api`.

| File | Change |
|---|---|
| `app/Enum/MailerDriverEnum.php` (new) | `SMTP = 'smtp'`, `POSTFIX = 'postfix'` |
| `configs/app.php`, `mailer` | `driver` through `MailerDriverEnum::from()`; `dsn` doesn't change |
| `configs/container/container_bindings.php` | `TransportInterface` binding, created from `mailer.dsn`, replaces the `MailerInterface` binding |
| `app/Service/Contract/EmailServiceInterface.php` (new) | `send(TemplatedEmail $message, string $emailType, UserInterface $user): void` |
| `app/Service/Implementation/EmailService.php` (new) | renders the message, sends it through `TransportInterface`, logs the result, throws a refusal again |
| `configs/container/container_bindings.php`, `#region Services` | binding of `EmailServiceInterface` |
| `app/Mail/SignUpEmail.php`, `app/Mail/PasswordResetEmail.php` | depend only on `Config` and `EmailServiceInterface` |
| `test/Unit/Mail/EmailServiceTest.php` (new) | see Tests |
| `README.md`, section API Development | short part "Emails": both variables (the DSN is required), what a switch changes, and the log records; a refused email is also logged by the general error handler |

| Log record | Level | Context |
|---|---|---|
| `Email accepted` | info | `emailType` (`sign_up`, `password_reset`), `userUuid`, `queueId` |
| `Email not accepted` | error | `emailType`, `userUuid`, `reason` |

`queueId` is useful only with `postfix`. `LoggerService` masks addresses, also in `reason`.

## Acceptance criteria

- Without `MAILER_DRIVER` or with `smtp`, sign-up, resend and password reset work as today, errors included.
- With `postfix`, emails go to the Postfix address in `MAILER_DSN`.
- `MAILER_DRIVER=posfix` ends with an error.
- Every attempt to send makes exactly one of the two records, without an address, link or token.
- Unit tests and PHPStan pass; PHPCS reports nothing new in the touched files.

## Tests

- Automated, two for `EmailService`: an accepted email is rendered, sent and logged with the type, UUID and queue ID; a
  refused email is logged and the same exception is thrown again. None for the enum, the bindings and the email classes,
  which only build a message (`ai/rules/testing.md`).
- Manual, by the owner on dev after the deployment (no local test, the owner's decision): sign-up and password reset.
  Both emails arrive and the log has one `Email accepted` for each.

## Open questions

None.
