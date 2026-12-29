---
name: mcp-local-app-access
description: Inspect the running local Nette app through isolated Playwright MCP, including navigation and permitted login.
---

## MCP Local App Access

Use this skill for MCP-assisted exploration of the real local UI behind login. Use Chrome DevTools or another browser surface only when the user explicitly requests it.

### Tool selection

- Use direct `mcp__playwright__browser_*` tools, starting with `mcp__playwright__browser_navigate`, in Playwright MCP's own isolated Chromium instance.
- Do not initialize the in-app Browser plugin or use `agent.browsers.getForUrl()` for this workflow unless the user explicitly requests that browser surface.
- Do not infer Playwright MCP availability from `agent.browsers.list()`; it describes a different browser surface.
- If the direct Playwright tools are not visible, perform tool discovery for `mcp__playwright__browser_navigate` before reporting Playwright unavailable.
- When the user explicitly requests Chrome DevTools MCP, use that direct MCP tool family instead and keep the same target and authentication flow below.

### Target and login

1. Navigate directly to the requested URL. If no URL is given, use the configured local `PLAYWRIGHT_BASE_URL`. Reuse the running app and any authenticated session in your isolated browser.
2. If login is needed, verify the expected local instance **before filling anything**. Check that the final page and resolved form submission target both belong to that instance's origin (scheme, host, port) and login route. A supplied URL or a similar-looking form alone does not establish a trusted target. Stop on an unexpected origin or redirect.
3. A request to inspect the local app permits a configured tool to use `PLAYWRIGHT_LOGIN_USERNAME` and `PLAYWRIGHT_LOGIN_PASSWORD` from `.env.browser-tests` internally, only in that instance's real login form. Use the username field `input[name="username"]`, password label `Heslo`, and button `Přihlásit se`.
4. The app can restore the original page directly through a backlink. If you land on `Dashboard` instead, navigate back to the requested URL. A required password change blocks login verification. Do not change the account as part of inspection.
5. Verify the final route, including relevant query parameters, and a page-specific heading or landmark before reporting UI findings. Check console messages and page errors. Use snapshots for navigation and screenshots for layout.

### Credential handling

- Never inspect, print, edit, or commit `.env.browser-tests`. Keep credentials out of model context, URLs, generated code, logs, traces and tool output. Do not read the file through browser evaluation or interpolate secrets into browser scripts.
- The [test runner](../../../playwright.config.ts) loads its own configuration. A test run does not authenticate the isolated MCP browser.
- If the target is unreachable or the available tools cannot complete login without exposing credentials, report the limitation and continue with accessible pages and relevant source files.

### Safety rules

- Do not use MCP exploration for destructive actions unless the user explicitly asks for that exact flow.
- Prefer read-only navigation and inspection.
- Do not invent selectors or routes when the running UI is unavailable; inspect relevant source files instead and state that runtime exploration was not possible.
- For local PHP/Tracy issues discovered during exploration, also use the `tracy-debugging` skill.

### Related files

- `playwright.config.ts` loads `.env.browser-tests` through `dotenv`.
- `tests/Browser/support/env.ts` documents the required variable names.
- `tests/Browser/support/login.ts` contains the current login selectors.
