# Database Migrations

This document focuses exclusively on managing database schema changes using Doctrine Migrations.

## Kde se dají migrace spouštět

| Prostředí | Jak | Poznámka |
|---|---|---|
| Lokálně (Docker Compose) | `docker compose exec app ...` | appka běží ze zdrojáků, filesystem je zapisovatelný |
| k3s dev/prod | automaticky při nasazení (migrate Job); ručně jen čtecí příkazy přes `kubectl exec` | API běží jako DB uživatel `app` a z Docker image s **`readOnlyRootFilesystem: true`**, viz [Na serveru](#na-serveru-k3s-devprod) |

**Nové migrace se vždy vytváří jen lokálně** (`migrations:diff`/`migrations:generate`), commitnou do gitu a nasadí se normálně přes Docker image/CI — ne přímo na serveru. Na serveru je při nasazení spouští migrate Job, nikdy se tam negenerují ani nespouštějí ručně.

---

## Lokálně (Docker Compose)

Tyto příkazy spouštěj z hlavního adresáře, kde běží `docker compose`.

### Migrate to version (Up/Down)

By default, this runs all available migrations to reach the latest version.

```bash
sudo docker compose exec app php tracker migrations:migrate
```

**Parameters:**

- `[version]`: Target version (e.g., `latest`, `first`, or a specific timestamp like `20260126203937`).
- `--dry-run`: Only display the SQL queries without executing them.
- `--write-sql=[path]`: Saves the SQL queries to a file instead of executing them.
- `--allow-no-migration`: Do not throw an error if no migrations are available to run.
- `--all-or-nothing`: Wrap the entire migration in a single transaction (if supported by DB).
- `--query-time`: Show the time spent on each query.
- `--no-interaction` (`-n`): Execute without asking for confirmation (Safe for CI/CD).

### Execute specific migration

Manually run a single migration version up or down (locally only). New migrations throw in `down()` (forward-only, see [Na serveru](#na-serveru-k3s-devprod)), so `--down` works only for the old ones.

```bash
sudo docker compose exec app php tracker migrations:execute Version20260126203937 --down
```

**Parameters:**

- `--up`: Run the "up" method of the migration.
- `--down`: Run the "down" method of the migration.
- `--dry-run`: Display SQL without executing.
- `--write-sql=[path]`: Save SQL to a file.

### Check Status

```bash
sudo docker compose exec app php tracker migrations:status
```

### Generate Diff

Automatically generates a new migration file by comparing your current database entities with the database schema.

```bash
sudo docker compose exec app php tracker migrations:diff
```

**Parameters:**

- `--formatted`: Format the generated SQL.
- `--line-length`: Max line length for generated SQL.
- `--check-database-platform`: Check if the database platform is correct.
- `--allow-empty-diff`: Generate a migration even if no changes are detected.
- `--filter-expression`: Regex to filter which tables should be included in the diff.

### Generate Blank Migration

```bash
sudo docker compose exec app php tracker migrations:generate
```

### Current Version

```bash
sudo docker compose exec app php tracker migrations:current
```

### List All Migrations

```bash
sudo docker compose exec app php tracker migrations:list
```

### Sync Metadata

```bash
sudo docker compose exec app php tracker migrations:sync-metadata-storage
```

---

## Na serveru (k3s dev/prod)

Na serveru se migrace spouštějí **samy při každém nasazení**. Job `api-migrate` (ArgoCD PreSync
hook v `consumption-gitops`, `apps/api/base/migrate-job.yaml`) běží s novým image jako DB
uživatel `migrator` ještě předtím, než ArgoCD nasadí nové API:

1. zjistí, jestli čekají migrace (`migrations:up-to-date`),
2. jen když ano, udělá šifrovanou zálohu databáze (podsložka `premigrate/` u záloh),
3. spustí `migrations:migrate`.

Když Job selže, nasazení se zastaví a dál běží staré API. Job se nikdy neopakuje sám (migrace
nejsou transakční). Kontrola po nasazení a postup po chybě jsou v consumption-gitops
[`docs/DATABASE.md`](https://github.com/janribka-apps/consumption-gitops/blob/main/docs/DATABASE.md)
sekce 9.10.

Běžící API se připojuje jako `app` (jen `SELECT, INSERT, UPDATE, DELETE`), takže z podu API jdou
jen čtecí příkazy:

```bash
sudo kubectl -n consumption-dev exec deploy/api -c app -- php tracker migrations:status
sudo kubectl -n consumption-dev exec deploy/api -c app -- php tracker migrations:current
sudo kubectl -n consumption-dev exec deploy/api -c app -- php tracker migrations:list
```

> ⚠️ `migrations:migrate` ani `migrations:execute` (`--up`/`--down`) na serveru ručně
> nespouštěj: migrace patří do migrate Jobu (záloha, uživatel `migrator`, zastavení nasazení
> při chybě). `migrations:diff` a `migrations:generate` tam nejdou vůbec
> (`readOnlyRootFilesystem: true`): nová migrace vzniká lokálně a na server se dostane jen
> normálním nasazením (build → image → deploy).

### Postup pro novou migraci

Pravidla jsou v [`ai/rules/migrations.md`](ai/rules/migrations.md).

1. Lokálně `docker compose exec app php tracker migrations:diff`, zkontroluj vygenerovanou SQL.
2. Obsah `down()` nahraď `$this->throwIrreversibleMigrationException();`. Migrace jsou jen
   dopředné, `down()` se nikde nasazeném nespouští.
3. Rozbíjející změnu (přejmenování, smazání, změna typu, nový `NOT NULL` bez výchozí hodnoty)
   rozděl do víc verzí (expand/contract): migrace běží ještě se starým API a rollback schéma
   nevrací, takže stará verze API musí s novým schématem fungovat.
4. PR do `main` s typem, který vydá verzi (`feat`, `fix`, …, viz `CONTRIBUTING.md`). Po merge
   se verze nasadí do dev a migraci spustí migrate Job.
5. Ověř Job a appku (DATABASE sekce 9.10, „Kontrola po nasazení“).
6. Rollback = nasadit předchozí verzi (workflow **Deploy**, jen `v0.5.0` a novější; postup
   v DATABASE sekce 9.10). Schéma
   zůstane nové; starší image novější migrace nehlásí jako čekající, Job nic neudělá.
