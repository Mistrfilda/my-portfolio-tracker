---
name: docker-dev-environment
description: Spin up, initialize, reset, and clean up the local Docker development and testing environment defined in compose.dev.yaml.
---

## Docker Development & Testing Environment

Use this skill when you need a running, isolated local application stack (PHP 8.6, Nginx, MariaDB, Valkey, RabbitMQ) to run PHP checks or integration tests inside Docker, verify web/API behavior, or prepare a disposable test environment without disturbing a local host Apache/MariaDB setup.

- For production Docker images, Kubernetes manifests, and cluster rollouts, use [kubernetes-infrastructure](../kubernetes-infrastructure/SKILL.md).
- For Playwright MCP inspection of a running local UI, use [mcp-local-app-access](../mcp-local-app-access/SKILL.md).
- For writing PHPUnit tests, use [testing-conventions](../testing-conventions/SKILL.md).

### Stack overview

- Compose file: `compose.dev.yaml` (default project name `my-portfolio-tracker-dev`), targeting the `dev` stage in `docker/php/Dockerfile` (PHP 8.6-FPM, Composer, `python3`, running as `www-data`, no Chromium).
- Services and default loopback-only endpoints (overridable via environment variables):
	- Web UI & REST API: `http://127.0.0.1:8080` (`DEV_HTTP_PORT`)
	- Swagger OpenAPI contract: `http://127.0.0.1:8080/swagger-ui/openapi.yaml`
	- OAuth 2.1 discovery: `http://127.0.0.1:8080/.well-known/oauth-authorization-server`
	- MariaDB 13.1.2: `127.0.0.1:3307` (`DEV_DB_PORT`), user `portfolio`, password `dev` (root `dev`), databases `portfolio` and `my-portfolio-app-tracker-tests`
	- Valkey 9: internal service `valkey:6379` (no host port exposed)
	- RabbitMQ 4 Management UI: `http://127.0.0.1:15673` (`DEV_RABBITMQ_UI_PORT`), user `portfolio`, password `dev`
- Configuration and isolation:
	- Inside the `php` container, `DOCKER_DEV=1` enables Tracy debug mode and loads `config/config.dev.neon` in `src/Bootstrap.php`, pointing DB, Valkey, and RabbitMQ at the Docker services and disabling external Discord/monitoring webhooks.
	- `tests/Integration/IntegrationTestCase.php` skips the host-local `integration.test.local.neon` override when `DOCKER_DEV=1`.
	- The `dev-temp` volume isolates Nette DI cache at `/var/www/temp`. The repository bind mount shares source files, `vendor/`, `log/`, and `www/build/` with the host.
	- `docker/dev/nginx.conf` serves both `/build/` and `/my-portfolio-tracker/www/build/` from `www/build/`. If compiled frontend assets are missing or `assets/` changed, run `npm run build-dev` on the host.

### Preflight checks

Before starting or resetting containers:

1. Verify Docker is available:
   ```bash
   docker info --format '{{.ServerVersion}}'
   ```
   If Docker is unavailable, report the concrete runtime limitation instead of falling back to ad-hoc PHP servers.
2. Check the default project for running or stopped services and retained volumes:
   ```bash
   docker compose -p my-portfolio-tracker-dev -f compose.dev.yaml ps -a
   docker volume ls --filter label=com.docker.compose.project=my-portfolio-tracker-dev
   ```
   Treat the default project and its volumes as user-owned even when no containers remain. Reuse an existing running stack when appropriate by setting `mpt_project=my-portfolio-tracker-dev` for the diagnostic commands below. Leave its state intact unless the user requests a change.

### Start and bootstrap a clean test environment

1. For disposable work, generate a unique project name and choose three free loopback ports. Record the ID, name and ports for all subsequent commands, including across shell invocations. Replace the example ports if occupied.
   ```bash
   mpt_id=$(uuidgen | tr '[:upper:]' '[:lower:]')
   mpt_project="mpt-agent-${mpt_id:?}"
   DEV_HTTP_PORT=18080 DEV_DB_PORT=13307 DEV_RABBITMQ_UI_PORT=15674 \
     docker compose -p "${mpt_project:?}" -f compose.dev.yaml up -d --build --wait
   ```
2. Use `exec -T` in non-interactive shells. Install missing dependencies in the bind-mounted checkout before migrating the clean `portfolio` database:
   ```bash
   docker compose -p "${mpt_project:?}" -f compose.dev.yaml exec -T php composer install
   docker compose -p "${mpt_project:?}" -f compose.dev.yaml exec -T php composer migm
   ```
3. For UI or user-scoped API tests, follow the [local admin setup](../../../readme.md#run-the-web-app-locally) with the same project and `exec -T`. Accounts created by `user:create` must change their password in the web app before reaching the dashboard or authorizing OAuth.
4. Optional setup depending on the task:
	- Declare RabbitMQ exchanges and queues:
	  ```bash
	  docker compose -p "${mpt_project:?}" -f compose.dev.yaml exec -T php composer declare-queues
	  ```
	- Generate missing OAuth keys only when needed. The command writes to the host's bind-mounted `resources/oauth` and refuses to overwrite existing keys.
	  ```bash
	  docker compose -p "${mpt_project:?}" -f compose.dev.yaml exec -T php bin/console oauth:keys:generate
	  ```
	  For client registration and token flows, follow [OAuth client setup](../oauth2-server/references/client-setup.md#server-provisioning).
	- Download exchange rates only when the task explicitly needs live rates and outbound network access is allowed:
	  ```bash
	  docker compose -p "${mpt_project:?}" -f compose.dev.yaml exec -T php composer currency-download
	  ```

### Working with SQL dumps

- MariaDB executes `.sql`, `.sql.gz`, `.sql.xz`, and `.sql.zst` files in `docker/dev/db-init/` alphabetically only when the `dev-db-data-13.1` volume is initialized from scratch.
- `docker/dev/db-init/00-test-db.sql` is committed to provision `my-portfolio-app-tracker-tests` for integration tests; all other files in that directory are ignored by `.gitignore` and `.dockerignore`.
- To reload a dump in a disposable project, follow the cleanup rules below, then repeat `up` and migrations with the same project name and ports. Reset user-owned data only on an explicit reset request for that project.
- Treat user-supplied dumps in `docker/dev/db-init/` as potentially sensitive data: never stage, commit, copy into tracked files, or inspect private records unless explicitly requested.

### Running checks, tests, and diagnostics

- Follow the [AGENTS.md validation matrix](../../../AGENTS.md#validation-matrix). Run PHP checks inside the `php` container, for example:
  ```bash
  docker compose -p "${mpt_project:?}" -f compose.dev.yaml exec -T php composer test-unit
  ```
- Integration tests rebuild tables in `my-portfolio-app-tracker-tests`. Run integration suites (including `composer build-all`) and migrations sequentially when targeting the same database.
- Clear stale Nette DI cache inside `dev-temp` if container wiring changes behave unexpectedly:
  ```bash
  docker compose -p "${mpt_project:?}" -f compose.dev.yaml exec -T php composer clear
  ```
- Inspect runtime logs and errors:
  ```bash
  docker compose -p "${mpt_project:?}" -f compose.dev.yaml logs --tail=50 php
  docker compose -p "${mpt_project:?}" -f compose.dev.yaml logs --tail=50 nginx
  ```
  Application logs and Tracy exception snapshots are also written to `log/`; use [tracy-debugging](../tracy-debugging/SKILL.md) when diagnosing Tracy dumps.
- For browser checks, target the selected project's loopback HTTP port via `PLAYWRIGHT_BASE_URL` or navigate directly with Playwright MCP. Follow [mcp-local-app-access](../mcp-local-app-access/SKILL.md) for login. Only configured tools may load `.env.browser-tests` internally for the authorized local instance. Never read it directly, expose its contents, or modify it.

### Safety and cleanup rules

- Never use production `docker-compose.yaml` or `./deploy*.sh` scripts for local development or testing.
- Never read, print, or modify `config/config.local.neon` or `docker/config-docker.local.neon`.
- Clean up the disposable project only after verifying its recorded ID and confirming that this task created its containers and volumes. Starting a stack does not prove ownership of its volumes. Preserve resources of uncertain ownership.
  ```bash
  docker compose -p "mpt-agent-${mpt_id:?}" -f compose.dev.yaml down -v
  ```
