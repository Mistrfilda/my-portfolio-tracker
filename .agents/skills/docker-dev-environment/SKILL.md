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
	- Inside the `php` container, `DOCKER_DEV=1` enables Tracy debug mode and loads `config/config.dev.neon` last in `src/Bootstrap.php`, pointing DB, Valkey, and RabbitMQ at the Docker services and disabling external Discord/monitoring webhooks.
	- `tests/Integration/IntegrationTestCase.php` skips the host-local `integration.test.local.neon` override when `DOCKER_DEV=1`.
	- Only `/var/www/temp` lives in a Docker volume (`dev-temp`) so Nette DI cache stays isolated from host paths; source files, `vendor/`, `log/`, and `www/build/` are bind-mounted from the repository root.
	- `docker/dev/nginx.conf` serves both `/build/` and `/my-portfolio-tracker/www/build/` from `www/build/`. If compiled frontend assets are missing or `assets/` changed, run `npm run build-dev` on the host.

### Preflight checks

Before starting or resetting containers:

1. Verify Docker is available:
   ```bash
   docker info --format '{{.ServerVersion}}'
   ```
   If Docker is unavailable, report the concrete runtime limitation instead of falling back to ad-hoc PHP servers.
2. Check whether the default stack is already running:
   ```bash
   docker compose -f compose.dev.yaml ps
   ```
   - If the user already has `my-portfolio-tracker-dev` running, reuse it rather than running `down -v` (which destroys their local DB volume).
   - If you need a completely fresh, disposable instance alongside an already running user stack, start an isolated project with distinct ports:
     ```bash
     DEV_HTTP_PORT=18080 DEV_DB_PORT=13307 DEV_RABBITMQ_UI_PORT=15674 \
       docker compose -p mpt-agent-test -f compose.dev.yaml up -d --wait
     ```
     Pass `-p mpt-agent-test` to every follow-up `exec`, `logs`, and `down -v` command for that isolated stack.

### Start and bootstrap a clean test environment

1. Start (and build on first run or after `docker/php/Dockerfile` changes) and wait until services are healthy:
   ```bash
   docker compose -f compose.dev.yaml up -d --build --wait
   ```
2. Always use `exec -T` in non-interactive shells. Apply Doctrine migrations against the `portfolio` database:
   ```bash
   docker compose -f compose.dev.yaml exec -T php composer migm
   ```
3. Create a disposable local admin account when UI login or user-scoped API testing is needed (four positional arguments, non-interactive):
   ```bash
   docker compose -f compose.dev.yaml exec -T php bin/console user:create "Test Admin" testadmin test@example.com testpass123
   ```
4. Optional setup depending on the task:
	- Declare RabbitMQ exchanges and queues:
	  ```bash
	  docker compose -f compose.dev.yaml exec -T php composer declare-queues
	  ```
	- Generate OAuth 2.1 keys for API/OAuth flows (safe to run; does not overwrite existing keys in `resources/oauth`):
	  ```bash
	  docker compose -f compose.dev.yaml exec -T php bin/console oauth:keys:generate
	  ```
	  For client registration and token flows, follow [OAuth client setup](../oauth2-server/references/client-setup.md#server-provisioning).
	- Download exchange rates only when the task explicitly needs live rates and outbound network access is allowed:
	  ```bash
	  docker compose -f compose.dev.yaml exec -T php composer currency-download
	  ```

### Working with SQL dumps

- MariaDB executes `.sql`, `.sql.gz`, `.sql.xz`, and `.sql.zst` files in `docker/dev/db-init/` alphabetically only when the `dev-db-data-13.1` volume is initialized from scratch.
- `docker/dev/db-init/00-test-db.sql` is committed to provision `my-portfolio-app-tracker-tests` for integration tests; all other files in that directory are ignored by `.gitignore` and `.dockerignore`.
- To reload a dump or reset a dirty database in a disposable stack, recreate the volumes and run migrations if the dump predates the latest schema:
  ```bash
  docker compose -f compose.dev.yaml down -v
  docker compose -f compose.dev.yaml up -d --wait
  docker compose -f compose.dev.yaml exec -T php composer migm
  ```
- Treat user-supplied dumps in `docker/dev/db-init/` as potentially sensitive data: never stage, commit, copy into tracked files, or inspect private records unless explicitly requested.

### Running checks, tests, and diagnostics

- Run PHP tooling inside the `php` container (which provides the required PHP 8.6 runtime and extensions):
  ```bash
  docker compose -f compose.dev.yaml exec -T php composer cs-fix
  docker compose -f compose.dev.yaml exec -T php composer build-all
  docker compose -f compose.dev.yaml exec -T php composer test-unit
  docker compose -f compose.dev.yaml exec -T php composer test-integration
  ```
- Do not run `composer test-integration` or `composer migm` concurrently against the same database; integration tests rebuild tables in `my-portfolio-app-tracker-tests`.
- Follow the [AGENTS.md validation matrix](../../../AGENTS.md#validation-matrix) to decide which checks are required for your changes.
- Clear stale Nette DI cache inside `dev-temp` if container wiring changes behave unexpectedly:
  ```bash
  docker compose -f compose.dev.yaml exec -T php composer clear
  ```
- Inspect runtime logs and errors:
  ```bash
  docker compose -f compose.dev.yaml logs --tail=50 php
  docker compose -f compose.dev.yaml logs --tail=50 nginx
  ```
  Application logs and Tracy exception snapshots are also written to `log/`; use [tracy-debugging](../tracy-debugging/SKILL.md) when diagnosing Tracy dumps.
- When verifying the Docker stack in Playwright without modifying the user's `.env.browser-tests`, pass `PLAYWRIGHT_BASE_URL=http://127.0.0.1:8080` in the command environment or navigate directly to `http://127.0.0.1:8080` via Playwright MCP.

### Safety and cleanup rules

- Never use production `docker-compose.yaml` or `./deploy*.sh` scripts for local development or testing.
- Never read, print, or modify `config/config.local.neon`, `docker/config-docker.local.neon`, or `.env.browser-tests`.
- If you started a stack solely for task verification (especially a named `-p` stack), clean it up when finished:
  ```bash
  docker compose -f compose.dev.yaml down -v
  ```
  Do not stop or wipe a `my-portfolio-tracker-dev` stack that was already running before your task began unless the user explicitly asked for a reset.
