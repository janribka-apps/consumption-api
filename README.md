## Static code analysis

For instructions on how to check your code for errors using PHPStan (static analysis), see [STATIC_ANALYSIS.md](./STATIC_ANALYSIS.md).

Basic usage:

```
vendor/bin/phpstan analyse app
```

See the documentation file for more details and options.

# JR Consumption Tracker

A comprehensive consumption tracking system for monitoring and managing utilities and resources usage.

## 📋 Overview

This organization contains all repositories related to the Consumption Tracker project - a web-based application designed to help users track, analyze, and manage their consumption data (electricity, water, gas, etc.).

## 🏗️ Project Structure

The project is divided into separate repositories for better organization and maintainability:

### Repositories

#### `consumption-api`

Backend REST API built with PHP that handles all business logic, data processing, and database operations.

- **Tech Stack**: PHP 8.4+, MySQL
- **Purpose**: Core API for consumption data management
- **Structure**:
  - `/docker` - Docker development environment
  - `/src` - Complete API application code

## 🚀 Getting Started

### Generování aplikačního klíče

Pro vygenerování nového aplikačního klíče spusť v adresáři `src/api` příkaz:

```bash
php tracker app:generate-key
```

Tento příkaz vytvoří a uloží nový klíč do konfiguračního souboru podle nastavení projektu.

## Docker commands

For a list of useful Docker commands for development and troubleshooting, see [DOCKER_COMMANDS.md](./DOCKER_COMMANDS.md).

Basic examples:

```
sudo docker compose start
sudo docker compose stop
sudo docker compose exec app bash
```

See the documentation file for more details and additional commands.

## Database migrations

For all commands related to database migrations and Docker usage, see [MIGRATIONS.md](./MIGRATIONS.md).

Basic migration workflow (inside Docker):

```
sudo docker compose exec app php tracker migrations:diff
sudo docker compose exec app php tracker migrations:migrate
sudo docker compose exec app php tracker migrations:status
```

On the server (k3s) migrations run automatically on every deploy (migrate Job, before the new API starts); do not run them by hand there.

See the documentation file for more details and additional commands.

## Running Fixtures

To load fixtures (test data) into the database, use the following command from the project root:

```
sudo docker compose exec app php tracker fixtures:load
```

You will be prompted for confirmation before the fixtures are loaded. This command will overwrite existing data in the database with the fixture data.

### On the server (k3s dev/prod)

Same command, `docker compose exec app` replaced with `kubectl exec` into the running Pod
(`-it` is required, not just `-i` — the confirmation prompt needs an interactive terminal):

```bash
sudo kubectl exec -n consumption-dev -it deploy/api -c app -- php tracker fixtures:load
```

⚠️ This purges and overwrites data in every table it touches — never run it against an
environment with real data you want to keep.

### Prerequisites

- Docker & Docker Compose
- Git
- Node.js 26 for the frontend and the release tooling (version in `.nvmrc`)
- Composer (for backend, runs in Docker)

### Quick Start

1. **Clone the repositories**

```bash
mkdir janribka-apps
cd janribka-apps

# Clone API
git clone git@github.com:janribka-apps/consumption-api.git

# Clone Web
git clone git@github.com:janribka-apps/consumption-web.git
```

2. **Start the API**

```bash
cd consumption-api
cp src/.env.example src/.env
cd docker
docker-compose up -d
docker-compose exec php composer install
```

3. **Start the Web Application**

```bash
cd consumption-web
npm install
npm run dev
```

## 🔧 Development

Each repository contains its own detailed README with specific setup instructions, development guidelines, and contribution rules.

### API Development

- API runs on `http://localhost:8080`
- MySQL available on `localhost:3306`
- See `consumption-api/README.md` for details

#### Logs

The API logs through `LoggerService`. Three environment variables control it (local: `src/api/.env`, servers: the
Kubernetes ConfigMap):

| Variable     | Values                               | Default                                 |
| ------------ | ------------------------------------ | --------------------------------------- |
| `LOG_LEVEL`  | `debug`, `info`, `warning`, `error`  | `info`                                  |
| `LOG_FORMAT` | `json`, `text`                       | `json`                                  |
| `LOG_FILE`   | path, a relative one from `src/api`  | empty = container output (stderr)       |

On servers `LOG_FILE` must stay unset, so the logs go to the container output.

Local log files are in `src/api/storage/logs`:

- `app.log`: application log, with `LOG_FILE=storage/logs/app.log`
- `php_errors.log`: PHP errors (`docker/local.ini`)

After a fresh checkout make the folder writable for the container: `chmod 0777 src/api/storage/logs`. The files are not
rotated; delete them by hand when they grow.

#### Emails

The API sends emails to the address in `MAILER_DSN`. `MAILER_DRIVER` only names what is behind that address and doesn't
change where emails go, so a switch changes both values. An unknown driver is an error, the API doesn't start with it.

| Variable        | Values                                          | Default  |
| --------------- | ----------------------------------------------- | -------- |
| `MAILER_DRIVER` | `smtp` (mail server), `postfix` (Postfix queue) | `smtp`   |
| `MAILER_DSN`    | address of the mail server or Postfix           | required |

Every attempt to send an email makes one log record:

- `Email accepted` (info): `emailType` (`sign_up`, `password_reset`), `userUuid`, `queueId`
- `Email not accepted` (error): `emailType`, `userUuid`, `reason`

A refused email is also logged by the general error handler, with its trace.

Accepted doesn't mean delivered: with `postfix` the email is only in the queue, and `queueId` finds it in the Postfix
log. With `smtp` the `queueId` has no use.

### Web Development

- Web app runs on `http://localhost:3000`
- Admin runs on `http://localhost:3001`
- See `consumption-web/README.md` for details

## 📚 Documentation

- [API Documentation](https://github.com/janribka-apps/consumption-api#readme)
- [Web Documentation](https://github.com/janribka-apps/consumption-web#readme)

## 🤝 Contributing

This is a personal project, but suggestions and feedback are welcome! Please open an issue in the relevant repository.

## 📄 License

This project is private and proprietary.

## 👤 Author

**Jan Ribka**

---

_Last updated: January 2026_
