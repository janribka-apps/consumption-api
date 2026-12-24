# Testing

Unit tests only (PHPUnit). Scope and commands: `CLAUDE.md`. Global limits (proportional tests, propose the list
first when more than about 10 new methods are needed) apply.

## Layout

- `src/api/test/Unit/<Feature>/<Subject>Test.php`, namespace `Test\Unit\<Feature>`, class `<Subject>Test extends TestCase`.
  Feature folders follow the use case (`Auth`), not the layer.
- Suite `Unit` in `phpunit.xml`; one file: `vendor/bin/phpunit test/Unit/Auth/PasswordResetServiceTest.php`.

## Style (follow `PasswordResetServiceTest`)

- Properties typed `Interface|MockObject`, created with `$this->createMock(...)` in `setUp(): void`, then the
  subject is built with real constructor arguments in the same order as the constructor.
- Mock **interfaces** of collaborators (repositories, services). Mock a concrete class only where the production code
  injects one (`Config`, `Mail/*`). No real database, Redis, mail, filesystem or network.
- Method name `test<Behavior>` (`testAttemptResetRejectsExpiredToken`) with
  `#[TestDox('<Subject>: <method> <behaviour in plain English>')]` above it (import
  `PHPUnit\Framework\Attributes\TestDox`).
- Arrange / act / assert separated by blank lines. Verify interactions with
  `expects($this->once()|never())->method('x')->with(...)->willReturn(...)`; use `never()` to prove a branch
  did not run (for example "no email when the user does not exist").
- Assertions: `assertSame` for values and codes, `assertInstanceOf`, `assertTrue` / `assertFalse`,
  `assertArrayHasKey` + `assertContains` for error arrays. Do not mix in another assertion or mocking library
  (no Mockery, no Prophecy) and add no new test package.
- Exceptions: the existing tests call the method in a `try`, follow it with `$this->fail('Expected <Exception> …')`,
  and assert the code and `$e->errors` in the `catch`. Keep that form in files that already use it.
- Use `HttpStatusCode::X->value` for expected codes, error keys as in production (`['forbidden' => ['noUser']]`).

## What to test

- Services: each public use case, its main error branches (invalid token, expired, no user, reuse detection) and the
  security-relevant "must not happen" branches (`never()`).
- Pure helpers, mappers, DTO methods, request validators with their rules (mock the entity manager if needed).
- Not worth a test: entities' plain getters/setters, enums, DI bindings, routes, controllers that only delegate,
  Doctrine queries (they need a real database, so they are out of scope here).
- Merge near-identical cases into one test with a data provider only if the file already uses providers
  (`#[DataProvider]` from `PHPUnit\Framework\Attributes`); otherwise keep one case per test.
