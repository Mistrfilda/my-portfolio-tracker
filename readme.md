# My Portfolio Tracker

Personal finance and investment portfolio management application focused on long-term portfolio tracking, cash-flow overview, and automation around market data.

This repository contains the application code for my personal portfolio tracker. The app runs best in a Kubernetes environment, and the full infrastructure setup is available in the [kubedev repository](https://github.com/Mistrfilda/kubedev).

It is a monorepo: the web application and API stay at the root, the macOS desktop client lives in `clients/desktop/`, and `clients/ios/` reserves the future Swift/SwiftUI app. Each client has an independent build. See [desktop development and architecture](doc/desktop.md).

## What the application covers

- Tracking of stocks, dividends, cryptocurrencies, and Portu portfolios
- Portfolio valuation, allocation overview, and historical statistics
- Financial goals with automatic progress updates
- Expense and income tracking, including bank statement processing
- Automated downloads for prices, dividends, exchange rates, and other background jobs
- Notifications and monitoring for important events

## Technology Stack

### Backend
- **PHP 8.6** with **Nette Framework 3.1**
- **Doctrine ORM**
- **Symfony Console**
- **RabbitMQ** through [mistrfilda/amqp](https://packagist.org/packages/mistrfilda/amqp)
- **Redis / Valkey** through [mistrfilda/redis](https://packagist.org/packages/mistrfilda/redis) and native `ext-redis`
- **Monolog**

### Web frontend
- **Tailwind CSS 4**
- **TypeScript**
- **AlpineJS**
- **Chart.js**
- **Naja**

### Desktop
- **Electron** for macOS arm64
- **React** and **TypeScript**
- **shadcn/ui**, **Radix UI**, and **Tailwind CSS 4**
- **electron-vite** and **electron-builder**

### Infrastructure
- **Docker**
- **Kubernetes**

## Main modules

- `src/Stock` - stock assets, positions, dividends, valuations, and AI analysis
- `src/Portu` - Portu robo-advisor portfolios and positions
- `src/Crypto` - cryptocurrency tracking
- `src/Currency` - exchange rates and currency conversions
- `src/Cash` - expenses, bank imports, and income tracking
- `src/Goal` - portfolio and income goals
- `src/JobRequest` - asynchronous processing; `mistrfilda/amqp` provides queue transport and commands, wired in `config/rabbitmq.neon`
- `src/UI` - shared presenters, controls, datagrids, forms, filters, and charts
- `src/Api` and `src/OAuth2` - REST API and OAuth authorization, including client registration commands
- `src/Mcp` - read-only MCP (Model Context Protocol) Streamable HTTP server (`/api/mcp`) for local LAN AI clients; see [MCP setup and tool overview](doc/mcp.md)

The [OAuth2 server skill](.agents/skills/oauth2-server/SKILL.md) covers maintenance rules, scopes, sensor compatibility, and per-account API ownership. Its [client setup reference](.agents/skills/oauth2-server/references/client-setup.md) describes deployment, registration commands, and mobile/desktop integration.

## Core functionality

### Investments
- Stock portfolio management with open and closed positions
- Dividend history, yield tracking, and dividend-related automation
- Cryptocurrency tracking
- Portu portfolio overview and price records
- Multi-currency valuation with exchange-rate support

### Finance overview
- Expense tracking and categorization
- Bank statement import and parsing
- Work income tracking
- Financial goal management and progress monitoring

### Analytics and automation
- Portfolio value, invested amount, profit/loss, and allocation charts
- Historical statistics and visualizations
- Automated downloads for prices, dividends, valuations, and exchange rates
- RabbitMQ-based background processing for heavier tasks
- Monitoring and notifications for selected events

## Project structure

- `src/` - main PHP application code
- `assets/` - frontend assets, TypeScript, CSS, and SVG icons
- `tests/` - PHPUnit tests
- `config/` - Nette and local environment configuration
- `docker/` - Docker-related configuration
- `migrations/` - database migrations
- `puppeter/` - Node.js scripts for scraping and data downloads
- `clients/desktop/` - macOS client with its own npm manifest, lockfile, and tests
- `clients/ios/` - reserved for the native Swift/SwiftUI application

## Local development

### Requirements
- PHP 8.6 with the latest security patches and PhpRedis (`ext-redis`) 6.4.0 or later within 6.x.
- Composer
- Node.js 26 and npm 11.10+ within npm 11 (required for the 5-day `min-release-age` install policy); the root `.nvmrc` selects Node 26 for all three npm projects.
- Docker
- MariaDB/MySQL and RabbitMQ via Docker or another local setup
- Redis or Valkey for application cache and sessions

The web build uses standalone Vite and the Tailwind CSS 4 plugin in `vite.config.mjs`. Run `npm run build-dev` after installing dependencies to create `www/build/admin/.vite/manifest.json`. The Latte tags `{viteCss 'assets/app.ts'}` and `{viteJs 'assets/app.ts'}` resolve versioned files relative to the application base path. PDF reports read the same stylesheets from disk. Production builds write to `www/prod-build/build/admin` for the PHP and nginx images.

Tailwind scans `src/` and `assets/`. Keep class names assembled by PHP in the `@source inline` directives in `assets/css/index.css`. Both finite builds check TypeScript before bundling. Watch mode writes files to disk for the local web server. Refresh the browser to see changes and use `npm run typecheck -- --watch` for continuous type checking.

Naja 3 handles AJAX and snippet history. Chart canvases remain outside AJAX snippets, as enforced by `ChartControl`, so their data refresh can use `complete` independently of snippet update timing. Code that needs updated snippet DOM must use `snippetHandler`'s `afterUpdate` event.

Puppeteer 25.19 downloads Chrome for Testing 158 locally. The PHP Dockerfile skips the download and pins Chromium 156 at `/usr/bin/chromium`. When upgrading Puppeteer, review and renew the version-specific `allowScripts` entry in `puppeter/package.json` and check compatibility with the pinned Chromium.

### Useful commands
- Frontend watch mode: `npm run watch-dev`
- Production frontend build: `npm run build-prod`
- Unit tests: `composer test-unit`
- Integration tests: `composer test-integration`
- Structural checks for `AGENTS.md`, skills and their reference links, and Codex TOML syntax: `composer agent-docs`. This does not assess instruction quality or validate every Codex setting against its runtime schema.
- Full project verification: `composer build-all`

### Docker local development

`compose.dev.yaml` provides a lightweight local development stack (`php`, `nginx`, `db`, `valkey`, `rabbitmq`) designed to run alongside a local Apache/Homebrew setup without port conflicts:

- Web UI & API: `http://localhost:8080` (`DEV_HTTP_PORT`)
- MariaDB: `127.0.0.1:3307` (`DEV_DB_PORT`, database `portfolio`, user `portfolio`, password `dev`)
- RabbitMQ Management UI: `http://localhost:15673` (`DEV_RABBITMQ_UI_PORT`, user `portfolio`, password `dev`)

Start the stack (runs `npm run watch-dev` on the host as usual; nginx serves the existing `www/build` output):

```bash
docker compose -f compose.dev.yaml up -d --build
```

Inside the `php` container, `DOCKER_DEV=1` enables Tracy debug mode and loads `config/config.dev.neon` last to point the application at the Docker services and disable external Discord/monitoring webhooks. Only `/var/www/temp` is stored in a Docker volume so Nette DI cache stays isolated from host paths.

#### Database dumps and initialization

MariaDB 13.1.2 uses the same server collation (`utf8mb4_general_ci`) as the local Homebrew setup. With the default empty `old_mode`, `utf8` resolves to `utf8mb4`. Dumps from older versions may still contain `utf8mb3` columns. When adding a foreign key between text columns, match the character set and collation of the referenced column.

The first start initializes a separate `dev-db-data-13.1` volume and leaves the MariaDB 11.4 volume (`dev-db-data`) untouched. To keep data from 11.4, export the `portfolio` database with the old stack and place the SQL dump in `docker/dev/db-init/` before starting 13.1.

MariaDB runs every `.sql`, `.sql.gz`, `.sql.xz`, or `.sql.zst` file in `docker/dev/db-init/` alphabetically on first initialization. The committed `00-test-db.sql` provisions the integration-test database. Git and Docker builds ignore other files in that folder.

- **With a dump**: place your dump (for example `01-dump.sql.gz`) in `docker/dev/db-init/` before the first start, or reload it later by resetting volumes:
  ```bash
  docker compose -f compose.dev.yaml down -v
  docker compose -f compose.dev.yaml up -d
  ```
- **Without a dump (empty database)**: run migrations and create a local admin user:
  ```bash
  docker compose -f compose.dev.yaml exec php composer migm
  docker compose -f compose.dev.yaml exec php bin/console user:create "Admin" admin admin@example.com secret
  ```
- **Common container commands**:
  ```bash
  docker compose -f compose.dev.yaml exec php composer declare-queues
  docker compose -f compose.dev.yaml exec php composer test-integration
  docker compose -f compose.dev.yaml logs -f php
  ```

### Desktop development and build

The desktop starts independently of a local PHP application or Docker. Account login connects to the server configured in `clients/desktop/src/main/auth/connection.json`:

```bash
npm --prefix clients/desktop ci
npm --prefix clients/desktop run dev
```

Build and verify the local macOS arm64 application and ZIP with `./build-desktop.sh`. Artifacts are written to `clients/desktop/artifacts/`, with a local ad-hoc signature and no notarization. OAuth login, encrypted session storage, refresh, logout and the personal portfolio dashboard are implemented. The dashboard displays valuation, allocation, performance, dividends, stock movers and exchange rates. See the [desktop guide](doc/desktop.md) for architecture, checks, UI conventions and connection configuration.

### OAuth client registration

Run these commands from the project root in the environment where the client should be registered. The OAuth database migration must already be applied.

Create a server integration using Client Credentials:

```bash
bin/console oauth:client:create "Reporting service" --scope=api:read
```

The command generates a `client_id` and a `client_secret`. Save the secret when it is displayed: only its hash is stored, so it cannot be retrieved later. Add `--json` for machine-readable output.

Create public clients for mobile and desktop applications:

```bash
bin/console oauth:client:create "Portfolio mobile" --public \
	--redirect-uri=com.example.portfolio:/oauth/callback \
	--scope=portfolio:read --scope=market:read

bin/console oauth:client:create "Portfolio desktop" --public \
	--redirect-uri=http://127.0.0.1:8000/oauth/callback \
	--scope=portfolio:read --scope=market:read
```

Public clients receive a `client_id` without a secret and use Authorization Code with S256 PKCE. Replace the example callback with the application's actual redirect URI. Repeat `--redirect-uri` or `--scope` for multiple values. Desktop/mobile authorization must explicitly request `scope=portfolio:read market:read`. The omitted-scope default remains `api:read` for existing integrations; `home:read` and `home:write` remain separate permissions.

Personal endpoints require a user token and return only that user's data. Client-credentials tokens can access ping and the shared stock catalog with `api:read`, and exchange rates/company dividends with `market:read`. They receive 403 on personal dashboard, portfolio, stock detail, `/me` and home endpoints. Existing sensor API keys continue to work only with devices owned by their configured user. See [resource ownership](.agents/skills/oauth2-server/references/client-setup.md#resource-ownership) for details.

To enable the dashboard scopes on an existing client:

```bash
bin/console oauth:client:scopes CLIENT_ID --scope=portfolio:read --scope=market:read
```

This replaces the entire allowlist. Include `--scope=api:read` too if the application still calls the older endpoints. A changed allowlist revokes all existing client tokens and requires new browser authorization; unchanged permissions leave tokens valid. Existing clients and tokens never acquire new scopes automatically, and refresh cannot add permissions.

### Desktop dashboard API

The [OpenAPI contract](doc/openapi.yaml) defines numeric responses and query validation for the [desktop dashboard and reports](doc/desktop.md#portfolio-dashboard).

| Endpoint | Required scope | Data |
| --- | --- | --- |
| `/api/v1/dashboard/summary` | `portfolio:read`, user token | CZK totals, stocks/crypto/Portu, annual dividends, remaining forecast, historical performance, best/worst owned stocks |
| `/api/v1/dashboard/history` | `portfolio:read`, user token | Balance history, monthly and yearly performance |
| `/api/v1/portfolio/statistics` | `portfolio:read`, user token | Monthly and yearly snapshots, profit breakdown, TWR, MWR and XIRR |
| `/api/v1/portfolio/period-reports` | `portfolio:read`, user token | Personal saved report dates and statuses, ten per page |
| `/api/v1/portfolio/period-reports/{id}` | `portfolio:read`, user token | Completed report with balance history, asset contributions, dividends and warnings |
| `/api/v1/portfolio/investment-plans` | `portfolio:read`, user token | Personal AI investment plans, newest first, ten per page |
| `/api/v1/portfolio/investment-plans/{id}` | `portfolio:read`, user token | Completed plan with its saved budget, allocations, reserve, risks and alternatives |
| `/api/v1/portfolio/goals` | `portfolio:read`, user token | Active goals and progress |
| `/api/v1/portfolio/goals/overview` | `portfolio:read`, user token | Goals by end year, monthly streaks, completed results and daily progress |
| `/api/v1/portfolio/crypto` | `portfolio:read`, user token | Open holdings, fractional purchases, broker costs and price history |
| `/api/v1/portfolio/crypto/closed` | `portfolio:read`, user token | Sales and CZK results at closing or historical rates |
| `/api/v1/portfolio/portu` | `portfolio:read`, user token | Portu positions, contributions, current balances and historical records |
| `/api/v1/portfolio/stocks` | `portfolio:read`, user token | Open stock holdings and purchases |
| `/api/v1/portfolio/stocks/closed` | `portfolio:read`, user token | Sales by company, annual gains, optional sale year and exchange rate mode |
| `/api/v1/portfolio/watchlist` | `portfolio:read`, user token | Personal targets with matching quotes and a separate shared watchlist |
| `/api/v1/portfolio/valuations` | `portfolio:read`, user token | Model, analyst and personal AI estimates for stocks enabled for valuation |
| `/api/v1/portfolio/stocks/{id}/research` | `portfolio:read`, user token | Price history, dividends, model details, own open share count and saved AI results |
| `/api/v1/portfolio/dividends/calendar` | `portfolio:read`, user token | Personal calendar, history and forecast by year and date basis |
| `/api/v1/portfolio/dividends?limit=8` | `portfolio:read`, user token | Latest personal dividend entitlements, including announced future events |
| `/api/v1/exchange-rates` | `market:read` | Twelve shared pairs, each with its effective date, update timestamp and source |
| `/api/v1/stock-dividends?limit=8` | `market:read` | Shared company events and per-share amounts, with inclusive `exDateFrom`/`exDateTo` filters and `sort=exDateDesc` or `exDateAsc` |

`/api/v1/me` accepts either `portfolio:read` or the existing `api:read`, always with a user token. Older endpoints retain `api:read`. Personal reports require `portfolio:read`. The two recent dividend lists accept a limit from 1 to 50 and default to 8. To reproduce the web dashboard's last-year company-dividend window, request `exDateFrom` equal to today minus 380 days and `sort=exDateAsc`.

Amounts are unformatted numbers, percentages use percentage points, and dates use ISO formats. Summary amounts use CZK and dividend lists retain their original currency. Annual dashboard dividends are grouped by ex-date year and include all recorded entitlements. No forecast or insufficient performance history returns `null` on the dashboard. An empty portfolio has zero totals and empty personal lists. `generatedAt` records response assembly. Prices may be older. Missing required rates return JSON 503 `data_unavailable` except in the dividend calendar, which reports incomplete totals via `missingRate`. Invalid parameters return JSON 400 `invalid_request`.

### OAuth client lifecycle

To replace a server client's secret or disable a client:

```bash
bin/console oauth:client:rotate-secret CLIENT_ID
bin/console oauth:client:disable CLIENT_ID
```

Both operations revoke the client's existing tokens. Before issuing tokens in a newly configured environment, generate the server keys once with `bin/console oauth:keys:generate`; these keys are shared by all clients and are not regenerated for each registration. See the [client setup reference](.agents/skills/oauth2-server/references/client-setup.md) for the complete integration flow.

Keys are stored in `resources/oauth` (`/var/resources/oauth` in Docker), excluded from Git and the Docker build context. Kubernetes manifests in the `kubedev` repository mount the `my-pt-oauth-pvc` volume there and initialize its ownership for `www-data`. Deploy an application image containing this path change together with the updated manifests, then generate keys once as the PHP worker's OS user:

```bash
kubectl -n default exec deployment/php-deployment -c php-container -- \
	su -s /bin/sh www-data -c 'cd /var && bin/console oauth:keys:generate'
```

Keep existing keys when migrating from `var/oauth`; do not regenerate them on every deployment. See the [server provisioning instructions](.agents/skills/oauth2-server/references/client-setup.md#server-provisioning) for migration, permissions, and backup requirements.

### Work income import ownership

The existing Harvest integration imports work income for `parameters.workMonthlyIncome.ownerUsername`, which defaults to `filip` in the public configuration. Existing local configurations need no additional setting. The configured account must exist; otherwise the command stops before downloading or saving data. The web overview uses the logged-in account, independently of the import owner.

This temporarily assigns the single Harvest configuration to one account. To assign that integration to another account, override only its owner alongside the existing Harvest settings:

```neon
parameters:
	workMonthlyIncome:
		ownerUsername: another-account
```

Income goals use the income records of the account that owns each goal.

### Browser smoke tests

Browser smoke tests use Playwright Test and are stored in `tests/Browser`. They are read-only checks against an already running local application; the test command does not start PHP, Docker, or the database.

Prepare the local environment file from the committed example:

```bash
cp .env.browser-tests.example .env.browser-tests
```

Fill in these values:

- `PLAYWRIGHT_BASE_URL` - URL of the local application, for example `http://localhost:8000`
- `PLAYWRIGHT_LOGIN_USERNAME` - local test user login
- `PLAYWRIGHT_LOGIN_PASSWORD` - local test user password

Before the first run, install the Chromium browser used by Playwright if it is not installed yet:

```bash
npx playwright install chromium
```

Run the smoke tests with:

```bash
npm run test-browser
```

`npm run test-browser` automatically builds frontend assets first via `npm run build-dev`. For interactive authoring/debugging, use:

```bash
npm run test-browser:ui
```

## Notes

- Local overrides belong in `config/config.local.neon` or `config/config-docker.local.neon`
- For the full Kubernetes-based environment, use the linked `kubedev` repository
