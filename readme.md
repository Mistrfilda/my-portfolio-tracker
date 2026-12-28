# My Portfolio Tracker

My Portfolio Tracker brings stocks, crypto and Portu investments into one portfolio on the web and macOS. It downloads market prices and exchange rates to show the total value in CZK.

## What you can do

- **Track performance** month by month and see how deposits and investment returns each contributed to portfolio growth.
- **Plan dividend income** with a calendar that shows payment dates and separates announced dividends from forecasts.
- **Research stocks** by comparing market prices with valuation models, analyst estimates and your own watchlist targets.
- **Set financial goals** for how much you invest, earn each month or collect in dividends after tax.
- **Review spending and income** by importing bank statements, categorizing expenses and calculating earnings from hours logged in Harvest.

## Run the web app locally

Install Docker Compose, Node.js 26 and npm 11 (11.10 or newer). Build the web assets on the host. [Compose](compose.dev.yaml) runs the PHP 8.6/Nette app, nginx, MariaDB, Valkey and RabbitMQ.

To start with existing data, put a dump such as `01-portfolio.sql.gz` in `docker/dev/db-init/` **before the first start**. MariaDB imports it only when creating the data volume.

Run these commands from the repository root.

```bash
npm ci
npm run build-dev
docker compose -f compose.dev.yaml up -d --build --wait
docker compose -f compose.dev.yaml exec php composer install
docker compose -f compose.dev.yaml exec php composer migm
```

If you started with an empty database, replace `<password>` and create a local admin account.

```bash
docker compose -f compose.dev.yaml exec php bin/console user:create "Local Admin" admin admin@example.com '<password>'
```

Sign in at [http://127.0.0.1:8080](http://127.0.0.1:8080). MariaDB listens on `127.0.0.1:3307` and the [RabbitMQ console](http://127.0.0.1:15673) on port 15673.

- **Frontend** — Run `npm run watch-dev` on the host and refresh the browser after each rebuild.
- **Background jobs** — Declare queues with `docker compose -f compose.dev.yaml exec php composer declare-queues`.
- **Harvest** — Set `parameters.workMonthlyIncome.ownerUsername` to the account that should receive imports. The username must exist and defaults to `filip`.

## macOS app

The Electron client connects to the server configured in `clients/desktop/src/main/auth/connection.json`. You can run it without starting the local web app.

```bash
npm --prefix clients/desktop ci
npm --prefix clients/desktop run dev
```

Run `./build-desktop.sh` to [build, install and open My Portfolio](doc/desktop.md#one-command-build) in `/Applications`. Use `./build-desktop.sh --build-only` to create just the Apple Silicon app and ZIP in `clients/desktop/artifacts/`.

### Desktop dashboard API

The [dashboard](doc/desktop.md#portfolio-dashboard) uses `portfolio:read` for personal data and `market:read` for shared market data. When [registering the desktop client](doc/desktop.md#upgrading-an-existing-desktop-registration), also grant `finance:read` and `portfolio:write` or sign-in will fail.

## Web checks

Integration tests rebuild their database tables. Run them separately from migrations and other integration tests against the same database.

```bash
npm run lint
docker compose -f compose.dev.yaml exec php composer test-unit
docker compose -f compose.dev.yaml exec php composer test-integration
```

For all PHP checks, including both test suites, run `docker compose -f compose.dev.yaml exec php composer build-all`.

For browser tests, keep the web app running. Copy `.env.browser-tests.example` to `.env.browser-tests` and set the local URL and login credentials. Install Chromium once with `npx playwright install chromium`, then run `npm run test-browser`.

## Reference

- [REST API](doc/openapi.yaml) · [Local Swagger UI](http://127.0.0.1:8080/swagger-ui/)
- [OAuth server keys and client registration](.agents/skills/oauth2-server/references/client-setup.md)
- [Read-only MCP server](doc/mcp.md) at `/api/mcp`
- [Kubernetes deployment](https://github.com/Mistrfilda/kubedev)
