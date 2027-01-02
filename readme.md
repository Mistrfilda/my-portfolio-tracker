# My Portfolio Tracker

My Portfolio Tracker is a self-hosted app for managing investments, researching stocks and planning your finances on the web and macOS. It uses your portfolio history and actual spending to estimate when your investments could cover your living expenses.

## Portfolio performance and dividends

- **Track stocks, crypto and managed investments** in one place. Record stock trades by broker, review open and closed positions and update managed portfolio balances. Background jobs download market prices and exchange rates.
- **Measure performance** by separating deposits from investment returns. Compare time-weighted returns across months or years and see how much each holding contributed.
- **Forecast dividend income** by company and month. Check payment dates, distinguish announced dividends from estimates and compare scenarios after tax.

## Stock research and investment planning

- **Research stocks** by comparing company fundamentals and dividend safety. Check market prices against fair value estimates from several models, analyst forecasts and your own watchlist targets.
- **Simulate a purchase** through the [read-only MCP server](doc/mcp.md) to see how it would change your average purchase price, sector exposure and estimated annual dividends.
- **Build an investment plan** for a specific budget. Export portfolio data from the web app for AI analysis in Codex, then import the plan to review proposed purchases, risks and alternatives.

## Personal finances and long-term goals

- **Review spending** by importing bank statements in supported CSV or PDF formats and breaking down expenses by category and tag.
- **Track work income** from hours logged in Harvest. Combine time entries with GitLab issues to prepare standup notes and export work reports as PDFs.
- **Estimate Czech taxes and insurance contributions** as a self-employed investor. Review work income, stock sales and dividends, then compare projected payments with advances already paid.
- **Set recurring goals** for how much you invest, earn or collect in dividends after tax. Get [macOS notifications](doc/desktop.md#macos-notifications) when you reach milestones.
- **Plan for financial independence** in the web app using your current portfolio and the past 12 months of spending and contributions. Adjust expected returns, inflation and the withdrawal rate to see how your target and timeline change.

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

### Optional TOTP pairing

**Pairing does not yet protect sign-in.** Users can register an authenticator and manage recovery codes. Web and OAuth sign-in, existing sessions and issued tokens are unchanged.

`parameters.twoFactorAuthentication.enabled` in [config/config.neon](config/config.neon) controls the settings page. [config/config.dev.neon](config/config.dev.neon) disables it for local Docker development, where no key is required. To try it locally, temporarily enable it in the development config and use an isolated test account and a separate test key.

Install the Composer dependencies and run the database migrations as usual (`composer migm`). Before pairing the first account, provide a dedicated key file at `twoFactorAuthentication.encryptionKeyFile`. To create the default file **once** on persistent storage, run this from the application root as the PHP worker user.

```sh
(
	umask 077
	set -C
	mkdir -p resources/totp && openssl rand 32 > resources/totp/encryption.key
)
```

The file contains exactly 32 random bytes in binary form. Mount the same file read-only for every instance and back it up separately from the database. Keep it across deployments. Replacing it makes existing TOTP secrets unreadable.

Use HTTPS outside localhost. Open **Zabezpečení** in the account menu and confirm your password. Use a TOTP app such as Bitwarden Authenticator, 1Password or LastPass Authenticator. Scan the QR code or enter the setup key manually, then enter the six-digit code within five minutes. Save the ten recovery codes when they appear. You can replace them with a password and a fresh authenticator code. If you lose your authenticator, use your password and one recovery code to disable pairing.

## macOS app

The [macOS client](doc/desktop.md#recording-portfolio-changes) lets you record stock trades, update managed portfolio balances and edit watchlists and dividend forecasts. Use the web app to import bank statements, run tax calculations and create investment plans.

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
