# Contributing

Tato sekce popisuje, jak vyvíjet, jak fungují branche, a jak se appka nasazuje/vydává.

## Vývoj

Appka lokálně běží přes Docker Compose (appka + Nginx, MySQL, Redis, phpMyAdmin, Mailhog,
Xdebug) — kompletní příkazy jsou v [`DOCKER_COMMANDS.md`](DOCKER_COMMANDS.md). Rychlý start:

```bash
cd docker
docker compose up -d
```

## Branch strategie

Jedna integrační větev, žádná `develop`:

```
<typ>/xxx (feat/, fix/, ...)  → PR do main (jen squash merge)
merge do main                 → semantic-release: nova verze vX.Y.Z + GitHub Release
                                → image vX.Y.Z-<sha7> v GHCR → automaticky do "dev"
workflow Deploy (rucne)       → libovolna verze do libovolneho prostredi (i rollback)
```

- **Větve `<typ>/<název>`** — typ je typ commitu: `feat/`, `fix/`, `chore/`, `docs/`,
  `refactor/`, `test/`, `ci/`, `perf/`, `build/`. Vytváříš z `main`, PR míří zpátky do
  `main`. CI (testy, PHPStan, Docker build test) proběhne na PR, appka se ale nikam
  nenasazuje.
- **Název PR** je ve formátu Conventional Commits (`fix(auth): popis`), PR se merguje
  jen squashem a název se stane commitem v `main`. Sdílená kontrola `pr / PR title + labels`
  (workflow `pr-title-labels.yml`, volá `pr-title-labels.yml@v1` z repa `janribka-apps/.github`)
  název zkontroluje a doplní labely: `typ:` podle typu (`feat`, `perf` → `typ:funkce`; `fix`,
  `revert` → `typ:chyba`; `refactor`, `chore` → `typ:uklid`; `docs`, `test`, `ci`,
  `build` → `typ:ukol`) a `oblast:api`, pokud chybí (`oblast:admin` pro admin endpointy).
  Název PR zároveň určuje, jestli a jaká vznikne verze (viz níže).
- **`main`** — po každém merge CI zjistí, jestli od posledního tagu přibyl commit, který
  zakládá novou verzi. Pokud ano, vznikne verze, image a nasazení do "dev"
  (`https://spotreba-energie.local/api/`) bez jakéhokoliv ručního zásahu. Žádné SSH na
  server, žádný ruční `kubectl apply`, žádný ruční tag.

Jak přesně appka běží v Kubernetes (dev/prod rozdíly, jak funguje sdílený Docker image
napříč prostředími) je popsané v `consumption-gitops` repu,
[`docs/DEPLOYMENT_GUIDE.md`](https://github.com/janribka-apps/consumption-gitops/blob/main/docs/DEPLOYMENT_GUIDE.md).

## Vydávání verzí

Verze vydává automaticky [semantic-release](https://semantic-release.gitbook.io/)
(konfigurace [`.releaserc.json`](.releaserc.json)) při každém merge do `main` — žádné
ruční skripty, žádný ruční tag, žádný `CHANGELOG.md`. Changelog jsou
[GitHub Releases](https://github.com/janribka-apps/consumption-api/releases).

| Typ v názvu PR | Nová verze |
| --- | --- |
| `feat` | minor (0.4.2 → 0.5.0) |
| `fix`, `perf`, `refactor`, `build`, `revert`, `chore(deps)` | patch (0.4.2 → 0.4.3) |
| `!` před dvojtečkou (např. `feat!: ...`) | major (0.4.2 → 1.0.0) |
| `docs`, `test`, `ci`, ostatní `chore` | žádná — bez image a bez nasazení |

Postup v CI (`php-api-ci.yml`, job `Release & Push Image`): dry run semantic-release
zjistí další verzi → build image s `APP_VERSION=X.Y.Z` → kontrola podpory verze PHP → Trivy scan → push
`ghcr.io/janribka-apps/consumption-api:vX.Y.Z-<sha7>` → teprve potom tag `vX.Y.Z`
a GitHub Release → nasazení do dev. Když build nebo kontrola selže, verze nevznikne.

Base image `php:8.4-fpm` je v `docker/Dockerfile.prod` i `docker/Dockerfile` připnutý digestem. Trivy PHP
nevidí (oficiální image ho kompiluje ze zdrojáků), proto Dependabot jednou měsíčně otevře PR
`chore(deps): bump php ...` s novým digestem (opravné verze PHP a přestavěný Debian). Když CI projde,
mergni ho: vznikne patch verze a nasadí se do dev. Přechod na novou větev PHP (8.5) je ruční PR; kontrola
podpory verze PHP selže, když 8.4 přestane dostávat bezpečnostní opravy.

Verze semantic-release a jeho pluginů (včetně všech závislostí) jsou připnuté v
[`.github/release/package-lock.json`](.github/release/package-lock.json); CI je instaluje
přes `npm ci`. Aktualizace: v `.github/release` spusť
`npm install --ignore-scripts <balíček>@<verze>` a commitni `package.json` i lockfile.

Release job běží na Node.js podle [`.nvmrc`](.nvmrc) (jediný zdroj verze, teď `26`). `engines.node` v
`.github/release/package.json` s ní musí souhlasit (CI to kontroluje v jobu `Test + Lint + Static Analysis`)
a `engine-strict` v `.github/release/.npmrc` zastaví `npm` s chybou `EBADENGINE`, když lokálně běží jiná
major verze; přepni ji přes `nvm use` nebo `fnm use` v kořeni repa. Nová verze Node: změň `.nvmrc` a
`engines.node`.

## Nasazování

Image se staví jednou a stejný image jde do všech prostředí; liší se jen konfigurace
v gitops overlayi (ConfigMap, SealedSecret).

- **Běh „Deploy vX.Y.Z“:** po každé nové verzi spustí CI (krok **Start Deploy vX.Y.Z**)
  samostatný běh workflow **Deploy release** s názvem **Deploy vX.Y.Z**: nejdřív dev, pak prod.
  Souhrn běhu ukáže, která verze kam šla. Mergnutý PR dostane komentář „Released in vX.Y.Z“
  s odkazem na release a na tento běh.
- **Dev:** v běhu Deploy vX.Y.Z automaticky.
- **Ručně a rollback:** Actions → **Deploy** → Run workflow → prostředí a verze (např.
  `0.5.0` nebo `v0.5.0`, bez hashe commitu). Starší verze = rollback, jen na `v0.5.0`
  a novější; starší workflow odmítne (neloguje v JSON a do chybových výpisů mohla zapsat hesla,
  která by Alloy poslal do VictoriaLogs). Postup a kontroly: consumption-gitops
  `docs/DATABASE.md` sekce 9.10. Z terminálu:
  `gh workflow run deploy.yml -f environment=dev -f version=v0.5.0`.
- Workflow ověří, že verze i její image existují, a zapíše tag image do
  `apps/api/overlays/<prostředí>/kustomization.yaml` v `consumption-gitops`; ArgoCD ho
  do pár minut nasadí. Každé nasazení je vidět v GitHubu v záložce **Deployments**
  (GitHub Environments). Záznam znamená "zapsáno do gitops", ne "běží" — GitHub na
  ArgoCD nedosáhne, stav ověříš v ArgoCD.
- **Migrace databáze** spustí při každém nasazení migrate Job ještě před novým API (když čekají,
  nejdřív záloha, pak `migrations:migrate`). Když selže, nasazení se zastaví a běží dál staré API. Viz
  [`MIGRATIONS.md`](MIGRATIONS.md).
- **Prod:** v běhu Deploy vX.Y.Z po dev čeká krok **prod** na schválení v GitHub Environment
  `prod` (běh → **Review deployments** → `prod` → **Approve and deploy**; jen z `main`). Čekat
  může víc běhů najednou a schvaluješ je v libovolném pořadí; nic se samo neruší. Běh, který
  nikdo neschválí, GitHub po 30 dnech zruší. Souhrn běhu ukáže `stará → nová` verze, `unchanged`,
  nebo u starší verze **rollback** s upozorněním `prod rollback: vA -> vB`. Běh Deploy release
  jde spustit i ručně (Actions → **Deploy release** → verze) a chová se stejně.
- **Rollback prod:** schval (nebo u už schváleného spusť znovu job **prod**, **Re-run**) starší
  běh Deploy vX.Y.Z; jde to do 30 dnů od jeho spuštění. Starší verze ručně: Actions → **Deploy** →
  prostředí `prod` a verze (nebo `gh workflow run deploy.yml -f environment=prod -f version=v0.6.4`),
  se stejným schválením. Nasadí se, až bude prod server běžet (consumption-gitops
  `docs/DEPLOYMENT_GUIDE.md` sekce 7).
