# Architecture

App code is in `src/api/app` (namespace `JR\Tracker\`), config and routes in `src/api/configs`, migrations in
`src/api/migrations`. Directory names equal namespaces.

## Layers

`Controller → Service → Repository → EntityManagerService (Doctrine)` — calls go **down only**.

- **Controller** (`Controller/Web`, `Controller/Admin`): thin. Validate input with `RequestValidatorFactoryInterface`,
  build a DTO, call one service method, return a response. No business logic, no repository, no entity manager.
  Responses: `$this->responseFormatter->asJson($response, $data)` or
  `$response->withStatus(HttpStatusCode::CREATED->value)`.
- **Service** (`Service/Contract` + `Service/Implementation`): business logic and orchestration (tokens, cookies,
  session, mail). Depends on repositories and other services through their interfaces.
- **Repository** (`Repository/Contract` + `Repository/Implementation`): all Doctrine queries and writes, through
  `EntityManagerServiceInterface` (never `EntityManager` directly). Several writes that belong together go in
  `wrapInTransaction`. Queries use `findBy`/`findOneBy` or `createQueryBuilder` with named parameters.
- **RequestValidator**: one class per request, see `errors-validation.md`.
- **Middleware**: PSR-15, cross-cutting concerns only (auth, rate limit, CSRF, session).
- **Strategy** (`Strategy/Contract` + `Implementation`): behaviour that differs per `DomainContextEnum`
  (`WEB` / `ADMIN`), created by `AuthStrategyFactory`. Do not branch on the domain with `if` where a strategy exists.

## Contract / Implementation

- Every service, repository and entity has an interface, even with one implementation: the interface in `Contract/`,
  the class in `Implementation/`, with the same base name (`AuthServiceInterface` / `AuthService`,
  `UserInterface` / `User`).
- Depend on the interface; inject concrete classes only for `Config`, `ResponseFormatter`, `Mail/*`.
- New interface (except for entities): add the binding to `configs/container/container_bindings.php` in the matching
  `#region`, in the existing form `XInterface::class => fn(ContainerInterface $container) => $container->get(X::class)`.
  Concrete classes are autowired by PHP-DI.
- Dependencies are `private readonly` constructor promotion; no service locator, no new `$container->get()` in app
  code (existing exceptions: `RequestValidatorFactory`, `ExposeCsrfTokenMiddleware`).

## Data objects and enums

- `DataObject/Data`: immutable input/output DTOs (`public readonly` constructor properties). A change creates a
  new instance (`$data->withHashedPassword($hash)`).
- `DataObject/Config`: typed configuration objects built in the container from `Config`.
- `Enum/`: backed enums named `<Name>Enum` (`DomainContextEnum`), except `HttpStatusCode`. Use `->value` where a
  scalar is needed (`HttpStatusCode::NO_CONTENT->value`).

## Routes

- `configs/routes/web.php` and `configs/routes/parts/{web,admin}/...`: one function per group
  (`getWebAuthRoutes($web)`), registered in the matching `getWebRoutes` / `getAdminRoutes`.
- New endpoint = route + controller method + service method (+ validator, DTO, repository method when needed).

## Database

- Schema changes only via a Doctrine migration (`php tracker migrations:diff` / `migrations:migrate`, see
  `MIGRATIONS.md`); never edit an existing migration, never change the schema by hand.
- Entity changes (see `code-style.md`) and the migration go together. Migration rules (forward-only,
  expand/contract, rollback): `migrations.md`.
