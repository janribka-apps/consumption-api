# Code style

Tooling is the baseline: PSR-12 with a 2-space indent (`phpcs.xml`, `.php-cs-fixer.dist.php`) + PHPStan level 5.
Run `composer lint:fix -- <files>` and `composer lint:check -- <files>` on the files you touched, except migrations
(paths relative to `src/api`). The rules below explain and extend what the tools check.

## Formatting

- **2 spaces** indent (not PSR-12's 4). Class and method braces on their own line, control-structure braces on the
  same line. Every file starts with `<?php`, blank line, `declare(strict_types=1);`.
- Imports: one per line, alphabetical, no unused. Global classes are written with a backslash in code
  (`new \DateTime()`, `\DateTimeImmutable`), not imported.
- Short arrays, single-quoted strings, trailing comma in multi-line arrays. Blank line before `return`, `throw`,
  `try`, `break`, `continue`.
- Constructor promotion, one parameter per line, closing as `) {` + `}` with an empty body:

  ```php
  public function __construct(
    private readonly UserRepositoryInterface $userRepository,
    private readonly HashServiceInterface $hashService,
  ) {
  }
  ```

- Method with more than ~3 parameters or a signature longer than ~120 characters: one parameter per line.
  Chained calls: one `->` per line, indented once.
- Always declare parameter and return types (`: void`, `?UserInterface`). Use `array` returns only where the
  existing code does (service results); prefer a DTO for anything new and structured.
- Early guard, then the happy path: `if (!$user) { throw ...; }` instead of nested `else`.

## Naming

- Classes `PascalCase`; interfaces `<Name>Interface`; enums `<Name>Enum` (except `HttpStatusCode`); request
  validators `<Action>RequestValidator`; DTOs `<Action>Data`; tests `<Subject>Test`.
- Methods and variables `camelCase`, constants `UPPER_SNAKE_CASE`, enum cases `UPPER_SNAKE_CASE`.
- Service use-cases called from controllers start with `attempt` (`attemptLogin`, `attemptRefreshToken`); the
  private steps behind them are plain verbs (`login`, `logout`). Repository methods: `getBy<Field>`, `create`,
  `update`, `delete<Thing>`, `<thing>Exists`.
- Doctrine: table = singular camelCase entity name (`userPasswordReset`), primary key `id<EntityName>`, columns
  camelCase. Boolean getters are `getIsX()` / setters `setIsX()` (`getIsDisabled`, `getIsExpired`).
- Error and message keys are camelCase or dotted camelCase (`email.tooLong`, `noCookie`), never sentences.

## Entities

- Each entity: interface in `Entity/<Area>/Contract`, class in `Entity/<Area>/Implementation`, Doctrine PHP
  attributes (`#[Entity]`, `#[Table]`, `#[Column]`, `#[Index]`), `private` properties.
- Order: attributes/properties, `// Getters`, then `// Setters`. The interface repeats the same two sections.
- Setters are fluent and return `self`. Values owned by the entity are set inside the setter without a parameter
  (`setCreatedAt()`, `setUuid()`, `setToken()`); `\DateTime` for mutable, `\DateTimeImmutable` for created/verified
  timestamps (`datetime` vs `datetime_immutable` column types).
- Do not put queries or services in entities.

## Comments and docblocks

- Comments are **English**, explain *why* (a security reason, a non-obvious edge case), never narrate the code.
- Docblock only on controller public methods and on interface methods with non-trivial behaviour: summary line,
  `@param`, `@return`, `@throws`. No `@author`. Do not add docblocks that repeat the signature.
- Private methods of a service go at the end of the class inside `#region Private methods` … `#endregion`;
  public methods stay above it.
- No commented-out code. A new TODO states what and why, in English.

## Known bad spots — do not copy, do not "fix" unasked

- `!!$x` instead of `(bool) $x` (`UserRepository::refreshTokenExists`).
- A public method inside the private region (`AuthService::verifyRefreshToken`).
- Typos in existing names (`deleteRefreshTokes`, `Midlleware` in a TODO) and mixed `?T` / `T|null`.
- Czech comments, TODOs and the exception message `"Chyba ověření"`; very long one-line signatures.
- `ValidationException` thrown from services for non-validation cases is intended (see `errors-validation.md`).
- New code uses correct names and `?T`; existing names stay untouched unless the task is to rename them.
