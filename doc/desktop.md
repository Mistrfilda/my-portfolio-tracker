# Desktop and native clients

The repository is a monorepo with independent applications and dependency trees:

| Application | Location | Toolchain | Output |
| --- | --- | --- | --- |
| Web and REST API | Repository root | PHP/Nette, root npm assets | Existing Docker images |
| Desktop | `clients/desktop/` | Electron, React, TypeScript, Vite | macOS arm64 application and ZIP |
| iOS, planned | `clients/ios/` | Swift/SwiftUI and Xcode | Future iOS application |

The PHP application stays in place. There is no root npm workspace: installing or building the web does not install desktop dependencies. iOS will have its own native dependencies and build. The shared API contract is [OpenAPI](openapi.yaml), with separate client implementations for TypeScript and Swift.

## Current scope

The desktop includes a macOS window, sidebar navigation, appearance settings, public-client OAuth login, a personal dashboard, performance comparisons, saved reports, stock and cryptocurrency positions, a dividend calendar, watchlists, stock research, saved AI investment plans, Portu portfolios and investment goals. [Finance](#finance) covers expenses, work income, standup reports, financial independence and taxes. The app opens the server's login/consent page in the system browser, restores and refreshes the saved session, displays the user returned by `/api/v1/me`, and supports logout. You can record Portu balances, stock purchases and sales, manage portfolio goals and watchlist targets, and maintain dividend scenarios in the desktop app. Finance reports and projections are read-only. Saving a goal is a separate portfolio operation. Use the web application to create reports and investment plans.

The initial target is Apple Silicon (arm64), matching the development machine. Intel macOS, Windows, and Linux packages are not configured. The application identifier is `com.mistrfilda.portfolio.desktop`.

## Development

Requirements: macOS with a graphical session, Node.js 26 and npm 11.10 or newer within npm 11. Desktop dependencies have their own committed lockfile, exact direct versions, and the same five-day minimum release age as the web. First installation needs internet access. Electron bundles its own Node.js 24 runtime, so `@types/node` stays on 24 for main/preload compatibility even though the build tools run on Node 26.

Run from the repository root:

```bash
npm --prefix clients/desktop ci
npm --prefix clients/desktop run dev
```

The development command runs `electron-vite dev --watch`, starts Vite on `http://127.0.0.1:5173/`, and opens Electron. The port is fixed; if it is occupied, reuse or stop the existing desktop development process before starting another.

| Changed source | Development behavior |
| --- | --- |
| React components and CSS | Vite updates the open window, usually preserving component state |
| Preload | Recompile preload and reload the renderer |
| Main process | Recompile main and automatically restart Electron |
| Dependencies or build configuration | Stop and restart the development command; install dependencies when needed |

This is [electron-vite's development watch mode](https://electron-vite.org/guide/hmr-and-hot-reloading). Leave it running while editing; creating an application archive is unnecessary for ordinary development. Stop it before running `npm ci`, a production build, or packaging because these operations replace dependencies or share `out/` with the development build.

### PhpStorm and agent execution

For interactive development, open `clients/desktop/package.json` in PhpStorm and run its `dev` script using the gutter Run action or the npm tool window. The equivalent command from a normal terminal is `npm --prefix clients/desktop run dev`. Keep that development process running while Codex edits the source; its watcher performs the reloads and restarts in the same graphical session.

When Codex launches native checks on this machine, use PhpStorm MCP's `execute_terminal_command` with `executeInShell: false` and the absolute repository `projectPath`. A verified command is:

```text
npm --prefix /Users/filip/Sites/my-portfolio-tracker/clients/desktop run test:smoke
```

The direct-process setting avoids starting an interactive/login shell. Use the actual checkout path on another machine. The same mechanism can invoke `run dev`; do not start a second server when port 5173 is already in use. A tool timeout can return a partial log while development continues; check the listener before treating it as a stopped process. IDE execution keeps native processes in PhpStorm's graphical session. Builds and static checks can continue to run through the agent's ordinary command runner.

On 2026-10-18, the compiled application's native smoke test passed through PhpStorm, including window rendering, preload IPC, Node isolation, and appearance persistence. The IDE-started development watcher also successfully restarted Electron after a main-source change, with the replacement native process remaining alive. Launching from the agent's own command runner had instead aborted inside macOS `HIServices::_RegisterApplication` before application code. Prefer the verified IDE execution route; do not repeat that failing launch or use macOS's Reopen dialog as a development workflow. An npm run-point launch through MCP returned a generic process-start failure in this session; direct `execute_terminal_command` succeeded.

### Browser preview

A browser-only preview is available for layout inspection:

```bash
npm --prefix clients/desktop run dev:renderer
```

It uses the same port and renderer configuration. It has no Electron bridge, so the application version is only displayed in Electron. Use standalone Playwright MCP for browser inspection; the native smoke test verifies the actual bridge and Electron window.

### Switching branches

Stop desktop development before switching branches. Git leaves ignored dependencies and generated files on disk. A branch predating the desktop has no `clients/desktop/.gitignore`, so those remaining files can appear as untracked even though nothing new was created.

For this checkout, the following local patterns in `.git/info/exclude` keep those files ignored across branches. They are not committed. Use `git rev-parse --git-path info/exclude` to locate the appropriate file in another checkout or worktree:

```gitignore
/clients/desktop/node_modules/
/clients/desktop/out/
/clients/desktop/artifacts/
/clients/desktop/coverage/
/clients/desktop/test-results/
/clients/desktop/playwright-report/
/clients/desktop/*.tsbuildinfo
```

New source files remain visible to Git. Branches containing the monorepo setup already have the equivalent generated-file rules in the committed desktop ignore file. Run `npm --prefix clients/desktop ci` when switching to a different desktop lockfile.

## One-command build

From the repository root:

```bash
./build-desktop.sh
```

Use the same command for the first installation and subsequent updates. It builds the app, installs it at `/Applications/My Portfolio.app` and opens it. Pin this copy to the Dock. Save any edits first, as the script asks My Portfolio to quit during the update.

The script runs `npm ci`, checks lint/formatting/types/unit tests, compiles all three Electron layers, and packages the result. It quits a copy running from `artifacts/mac-arm64/` before packaging overwrites that directory. The installed copy keeps running until the new bundle has been copied and its identifier and signature verified. The script restores the previous installation if moving the new bundle into place or asking macOS to open it fails. It needs write access to `/Applications` and leaves the user profile alone. macOS may ask for Keychain access again after an ad-hoc signed update.

Use `./build-desktop.sh --build-only` to skip quitting, installing and opening the app. Quit any copy running from the build output first. Building does not need PHP, a database, Docker, API access, or an OAuth client. Native smoke testing is a separate command because it needs a graphical macOS session.

Outputs are ignored by Git:

- `clients/desktop/out/` — compiled main, preload, and renderer.
- `clients/desktop/artifacts/mac-arm64/My Portfolio.app` — packaged application used for installation.
- `clients/desktop/artifacts/*.zip` — archive containing the application.

This is a local build with an ad-hoc signature, without an Apple Developer ID certificate or notarization. Hardened runtime is disabled for this development package. It is not a public distribution release; macOS can restrict applications downloaded from other machines. Developer ID signing, notarization, and an update feed will be added when distribution is needed. The build uses no Developer ID credentials and does not publish artifacts.

The macOS application icon uses the web favicon artwork. `clients/desktop/build/icon.png` is a copy of `www/android-chrome-512x512.png`; electron-builder converts it to ICNS and registers it in the application bundle for Finder and the Dock. When the favicon changes, copy the source PNG again and rebuild the package. Packaging uses only the desktop copy, so it does not depend on the web build.

ZIP is the initial packaging target and does not need a mounted disk image. A DMG can be added with the distribution work; the agent environment returned `hdiutil: create failed - Device not configured` when that format was tested.

Useful individual commands:

| Command, from repository root | Purpose |
| --- | --- |
| `npm --prefix clients/desktop run check` | ESLint, Prettier, TypeScript, and unit tests |
| `npm --prefix clients/desktop run format` | Apply desktop formatting |
| `npm --prefix clients/desktop run build` | Compile without packaging |
| `npm --prefix clients/desktop run start` | Open the compiled application |
| `npm --prefix clients/desktop run test:smoke` | Test the compiled app in Electron; run build first |
| `npm --prefix clients/desktop run package:mac` | Package existing compiled output |

The smoke tests check rendering, navigation, the restricted preload bridge, Node isolation, appearance persistence, and starting/cancelling a PKCE login. Dashboard coverage includes loading, refresh failures/recovery, empty portfolios, null statistics, logout, both themes, and the minimum window size. Stock coverage also checks search, currency filtering, sorting, purchase details, and clearing personal data on account changes. Tests intercept the OS browser opener and install synthetic IPC responses only inside isolated test processes; they never log into the deployed server or use a real account or Keychain credential. The npm pre-test hook installs Electron before the timed tests begin. Each test creates and removes its own temporary profile. Set `DESKTOP_EXECUTABLE` to the absolute path of a packaged app's `Contents/MacOS/My Portfolio` executable to test that package.

Native tests need a graphical macOS session. Use the PhpStorm execution route described above when working through Codex on this machine. Browser preview cannot verify native IPC or Electron's process isolation.

Renderer minification uses Vite's Oxc minifier, and preload remains a single CommonJS bundle. TypeScript stays on 6.0.3 because typescript-eslint 8.77 requires TypeScript below 6.1.

The desktop manifest scopes security overrides to `app-builder-lib@26.18.1` for `minimatch`, `semver` and `tar`. The same override selects `node-gyp` 13.2 or newer in the 13.x line because 12.x uses the stream API removed in `tar` 8. When updating electron-builder, review whether these overrides are still needed, run `npm --prefix clients/desktop audit` and verify packaging with `./build-desktop.sh --build-only`.

Electron and renderer libraries are listed under `devDependencies` for packaging, but their binary/bundled code still ships in the application. An audit with `--omit=dev` therefore does not assess the desktop runtime.

## Source boundaries

```text
clients/desktop/
├── src/
│   ├── main/                  Electron lifecycle, native operations, asset protocol
│   │   ├── api/              Shared authenticated HTTP and runtime value validation
│   │   ├── auth/             Connection, PKCE callback, HTTP client, session and storage
│   │   ├── dashboard/        Dashboard reads and response contracts
│   │   ├── reports/          Portfolio and finance reads and response contracts
│   │   └── stocks/           Stock holdings reads and response contracts
│   ├── preload/               Small, typed bridge exposed to the renderer
│   ├── shared/                Serializable bridge contracts and channel names
│   └── renderer/
│       ├── index.html
│       └── src/
│           ├── app.tsx        Providers and memory router
│           ├── components/    Application layout and theme provider
│           │   └── ui/        Owned shadcn component source
│           ├── pages/         Overview, stocks, reports and appearance settings
│           ├── features/
│           │   ├── assets/    Cryptocurrency, Portu and goal reports
│           │   ├── dashboard/ Portfolio panels, loading and formatting
│           │   ├── finance/   Expenses, work income, standups, projections and taxes
│           │   ├── plans/     Saved AI investment plans and allocation details
│           │   ├── reports/   Sales, calendar, forecast and dividend history
│           │   ├── research/  Watchlists, prices, valuations and saved AI analyses
│           │   ├── statistics/ Period comparisons and saved portfolio reports
│           │   └── stocks/    Holdings, filtering and purchase details
│           ├── lib/           Theme and class-name helpers
│           └── styles.css     Tailwind and semantic theme tokens
├── tests/
│   ├── unit/                  Vitest boundary checks
│   └── smoke/                 Playwright controlling Electron
├── components.json            shadcn generator settings
├── electron.vite.config.ts    Main, preload, and renderer build
├── vite.renderer.config.ts    Shared renderer configuration and browser preview
└── electron-builder.yml       macOS packaging
```

Main owns operating-system capabilities. Preload exposes `getAppInfo()`, a `session` API (get state, sign in, cancel, retry, sign out, and subscribe to state changes), the argument-free `dashboard.get()` and `stocks.get()` operations, read-only report queries and typed portfolio operations.

- Stocks and dividends use `reports.closed(year, rates)`, `reports.dividends(year, basis)`, `reports.watchlist()`, `reports.valuations()` and `reports.research(stockId)`.
- Cryptocurrency, Portu and goals use `reports.crypto()`, `reports.cryptoClosed(rates)`, `reports.portu()` and `reports.goalOverview(year)`.
- Statistics use `reports.statistics()`, `reports.periodReports(page)` and `reports.periodReport(id)`.
- System information uses `reports.systemOverview()`.
- Saved AI analyses use `reports.aiAnalyses(page, type, search)` and `reports.aiAnalysis(id)`.
- Saved investment plans use `reports.investmentPlans(page)` and `reports.investmentPlan(id)`.
- Finance uses `reports.expenses(year, month)`, `reports.workIncome(year)`, `reports.independence(goalId)`, `reports.projection(input)`, `reports.workReports(page)`, `reports.workReport(id)` and `reports.taxes(year)`.

The renderer is ordinary React with no Node access. It cannot choose IPC channels, authentication URLs, API paths, HTTP headers or token values. Main validates every IPC sender and rejects unexpected arguments.

Compiled assets load from the internal `app://portfolio/index.html` URL. File resolution is confined to the renderer output directory. IPC validates the window, top-level frame, and exact renderer URL. New windows, page navigation, and unrequested browser permissions are denied. Development permits only the fixed loopback Vite URL; packaged apps ignore it. The production CSP allows bundled resources and contains no external API origins.

React Router uses in-memory navigation so application routes do not change the document URL. Appearance is the only state stored in renderer local storage.

## macOS notifications

Open **Portfolio → Oznámení** to see messages for the signed-in account, grouped by day, newest first. Select a message to open its section. **Načíst starší oznámení** loads the next 20 messages and **Obnovit** reloads the latest page. The center reads `GET /api/v1/notifications/history` with `portfolio:read` and keeps the results in memory while the screen is open. It includes messages addressed to the desktop even when banners were disabled. Local preview banners are excluded.

In **Nastavení → Oznámení a spuštění**, enable **Zobrazovat oznámení na tomto Macu**. The first banner is a local preview. Allow notifications for My Portfolio in macOS if prompted. The separate **Spouštět při přihlášení do macOS** switch uses the system login item and is only available in a packaged Mac app. Both features depend on macOS accepting the app signature. Check the [local build limitations](#one-command-build) if the preview fails or macOS refuses to register the login item.

With banners enabled and a user signed in, the main process polls `GET /api/v1/notifications` with `portfolio:read` every minute, including when the window is closed. It checks again after the account is revalidated on wake and backs off on errors. Quitting with ⌘Q stops polling. Banners and history use the same predefined destinations. Reading history does not change the banner delivery cursor.

Each account starts at the current server second. The app catches up after subsequent restarts. It stores only the per-account cursors in a private file under `userData/notifications/` scoped to the connection. Turning off notifications clears those cursors. A page is saved after macOS accepts its banners. A crash before saving can repeat the last page.

Deploy the PHP backend and update the notification worker before enabling producers that write the new `desktop` channel. The worker must recognize the new enum value even when dispatching Discord. The desktop feed reads eligible shared market announcements and the current user's messages directly from storage, independently of Discord delivery. No new queue, database migration or Apple push service is required.

To test the full path, sign in, enable desktop notifications and let the first poll finish. On the backend serving that app, run one of these commands with the signed-in username.

```bash
bin/console notification:test filip
bin/console notification:test filip --message="Pozdrav ze serveru"
```

The command saves one private desktop message without contacting Discord. Look for **Test oznámení** on the next poll and click it to open the overview.

## Portfolio dashboard

After login, the overview loads six GET endpoints.

- `/api/v1/dashboard/summary` provides open-position value, cost and profit in CZK, allocation by asset and stock trading currency, lifetime performance, annual dividend entitlements, the remaining dividend forecast and stock movers over one trading day, seven days and 30 days. Quote download times for stocks and crypto and the Portu update date help identify old data.
- `/api/v1/dashboard/history` provides portfolio balances, current year and month returns, and calendar statistics. Deploy the new backend route to enable history. On older servers the overview remains available with a history warning.
- `/api/v1/portfolio/dividends?limit=8` provides personal entitlements in the record currency and announced payment dates.
- `/api/v1/stock-dividends` supplies **Před rokem**. As on the web, this shows the first eight company events from 380 days ago, sorted by ex-date. Gross and net amounts are per share.
- `/api/v1/exchange-rates` returns twelve shared currency pairs with their effective dates and sources.
- `/api/v1/portfolio/goals` provides active goals and their stored progress. **Detail cílů** shows dates, change since the start, the plan to date and any available annual dividend forecast. **Vývoj cíle** selects that goal in its end year.

The dashboard shows **Měsíční cíle** first, followed by **Roční cíle** and **Další cíle portfolia** for weekly, quarterly and custom periods. Goals with matching dates share a time marker. Each card shows the current value and distance to the target above a four-part bar, with the start and target below. The fill uses the server's completion percentage, limited to 0–100%. A negative return stays visible even when the bar is empty. Spare columns show time and completion totals for the period. Empty and unavailable goals have distinct states. Both themes use semantic colors for gains and losses.

The dashboard uses `portfolio:read market:read`. The desktop also requests [the Finance and portfolio write permissions](#upgrading-an-existing-desktop-registration) at login. `src/main/dashboard/` validates numeric responses against the selected shapes in [OpenAPI](openapi.yaml) and returns only explicitly selected fields. HTTP stays in main with bounded response size, timeouts, no redirects/cookies/cache and token-free errors. `SessionService.readAuthenticated` serializes reads with rotating refresh and logout, permits at most one 401 retry and discards responses when logout starts. Overlapping dashboard loads share one in-flight request.

The React feature lives in `src/renderer/src/features/dashboard/`. Data loads on entry and through **Obnovit**. Sections fail independently. A failed manual refresh preserves that section's last successful data in memory with an explicit stale-data warning; initial failure shows an error without fabricated totals. Leaving the screen or losing the signed-in state discards the view, including after account changes. There is no disk cache of portfolio data.

Amounts and percentage points are formatted for Czech locale. Missing performance and forecasts remain unavailable, while real zero amounts remain zero. Annual dividends include future recorded entitlements. The summary timestamp records assembly time. Individual prices can have older timestamps.

The history chart compares value with invested capital. It defaults to one year when available and otherwise uses the longest range. Weekly and monthly views use daily balances. Longer ranges use monthly balances. The server calculates the time-weighted return for each range separately from the change in portfolio value including deposits. The calendar heatmap, bar chart and annual cards share the web dashboard's period statistics. Missing months stay blank.

Native tests use synthetic fixtures; verify the deployed account manually by starting the app, signing in if necessary, and opening **Přehled**. No test reads real credentials or production portfolios.

## System information

Open **Nastavení → Systémové informace** to see stock data coverage, last updates, other import counts and server deployment versions. The four lists use the same values as the web page at `/system-value/`. Times use the Prague time zone. A dash means no value has been recorded.

Deploy `GET /api/v1/system/overview` with the desktop update. It requires a user token with `portfolio:read`. The app requests the data when you open the page or select **Obnovit**.

## Portfolio statistics

**Statistiky** opens from the sidebar or a month or year card on the dashboard. Deploy the three GET routes in [OpenAPI](openapi.yaml) with the desktop update. They use the existing user token with `portfolio:read`. The dashboard keeps its original requests. Each statistics view loads when opened and on manual refresh.

**Výkonnost** reads `/api/v1/portfolio/statistics` from the web application's monthly and yearly statistics service. Select any two recorded periods or turn comparison off. The table shows the actual snapshot dates, including partial years, and subtracts the second period from the first. Return differences are in percentage points. Selecting a month in a year-over-year comparison pairs that month across both years when available. Missing months stay blank.

**Uložené přehledy** reads `/api/v1/portfolio/period-reports?page=1` in pages of ten, newest first. Only the authenticated owner's completed reports open via `/api/v1/portfolio/period-reports/{id}`. The detail shows the saved effective dates, calculation time, warnings, balances, asset contributions and dividend records. It never schedules a calculation or retries failed jobs. Internal processing errors stay on the server. Missing conversions keep the dividend's original amounts and an unavailable CZK value.

## Stocks and positions

**Akcie a pozice** loads `/api/v1/portfolio/stocks` with the existing `portfolio:read` scope. Deploy the backend endpoint together with the desktop change. It returns only the authenticated user's open stock positions, including holdings in disabled assets, following the web `/stock-asset-position-detail/` screen. Closed positions and other users' purchases are excluded server-side.

The screen shows total stock value, historical invested cost and profit in CZK, then holdings with prices, pieces, portfolio weights, gross dividend yields and broker-currency profits. Search accepts company names and tickers without requiring Czech diacritics. Currency filtering and sorting do not change portfolio totals or weights. Selecting a holding shows each purchase's date, pieces, unit price, stored broker cost, current value and profit, plus separate trading- and broker-currency summaries.

Movers link to the corresponding holding. Hover over a purchase marker or a table row to highlight both. Click to keep the selection. The vertical line marks the current quote. Click column headers to sort. Prices and absolute profits sort within each currency. The two dividend yield columns share a relative scale across all open holdings, including filtered rows. **Sloupce** controls visibility and yield colors. Only these appearance preferences persist alongside the theme.

Calculations reuse the existing stock position and currency services. Total invested CZK uses historical broker-cost conversions; individual broker costs retain their stored currencies. Dividend yields use the web's gross dividend events since 365 days ago, including announced future events, and are not personal net income or settled payments. A zero price or purchase-cost denominator yields an unavailable percentage. Quote timestamps are separate from the response assembly time.

Main validates and selects response fields, limits the stock response to 2 MiB, and uses the same authenticated session lifecycle as the dashboard. The page loads on entry and manual refresh, retains successful data with a warning after refresh failure, and clears it when leaving the page or changing accounts. Empty holdings, no search results and unavailable data have separate states. Backend integration tests cover user ownership, closed positions, authorization scopes and empty accounts; native tests use synthetic fixtures.

## Closed positions and dividend center

Deploy the closed positions and calendar routes with the updated [OpenAPI contract](openapi.yaml). They are read-only and use the desktop's existing user authorization with `portfolio:read`. Each report loads only when opened, when its year or calculation mode changes, or on manual refresh. Main restricts both responses to 4 MiB each. On a failed refresh, the renderer can show the last result for the same query with a warning. Switching accounts clears the report. An older server makes the individual report unavailable without affecting the dashboard.

**Uzavřené pozice** uses `GET /api/v1/portfolio/stocks/closed`. Default `rates=closing` converts both broker amounts at the closing rate. Select `historical` for the purchase and sale dates respectively. The all-time result includes the company's net dividends. Selecting a sale year shows dividends separately. The yearly chart always excludes dividends. Company search and broker selection narrow the list and expanded sales. Totals remain for all accounts in the selected period.

**Dividendy** uses `GET /api/v1/portfolio/dividends/calendar`. The server defaults to the current year and accepts years from 1900 through next year. Choose `basis=exDate` for entitlements or `basis=paymentDate` for payments. The monthly chart splits net CZK amounts at today's date and uses the web's ex-date conversion. The outlook distinguishes announced records from undated estimates in the user's finished default forecast. History shows personal gross and net amounts in their original currency. Missing exchange rates and unknown payment dates generate warnings and exclude affected amounts from the calendar. Records with no payment date remain searchable under their ex-date year.

**Predikce** loads the investor's saved scenarios from `GET /api/v1/portfolio/dividends/forecasts` and the selected scenario from `/forecasts/{id}` under the same prefix. The detail shows gross and net totals, the monthly breakdown with confirmed and estimated items, and amounts by company and currency.

**Oznámené** uses `GET /api/v1/portfolio/dividends/announcements`. Search by company or ticker, restrict the results to current holdings, or change the ordering. Filters apply before pagination across all dates, with 30 rows per page.

## Cryptocurrency, Portu and goals

Deploy these four GET endpoints with the desktop update. They require a user token with the existing `portfolio:read` scope. The dashboard still makes its original six requests. The sidebar and dashboard links load individual reports on demand. Main limits each response to 4 MiB. A failed manual refresh can retain the same query's previous result with a warning. A change of account clears the report.

**Kryptoměny** loads `/api/v1/portfolio/crypto`. The open view shows fractional purchases, original broker costs, each holding's share of the cryptocurrency portfolio and up to a year of quotes. A missing quote hides the combined value, return and weights. The closed view loads `/api/v1/portfolio/crypto/closed` separately. The default `rates=closing` converts both broker amounts on the sale date. With `rates=historical`, each amount uses its own transaction date.

**Portu** loads `/api/v1/portfolio/portu`. The summary covers all positions in CZK. Each position shows its own currency, contribution settings and current balance. The chart and table use saved balances and invested amounts through the latest record. The current balance can differ from that record.

**Cíle portfolia** loads `/api/v1/portfolio/goals/overview` by end year. Omitting `year` selects the server's current year. The web and desktop share the same results and streak calculation. Only completed goals count toward success rates. Select a month to inspect its recurring goals, or filter by status and choose an individual goal to compare recorded progress with its plan and target. The detail shows milestones at 25%, 50%, 75% and 100%. For active goals it shows the gap to the plan and the required monthly amount or projected net dividend income when applicable.

Use **Vytvořit cíl** or **Upravit cíl** in the desktop app. Saving selects the goal in its end year. The scheduled portfolio update starts eligible new goals. **Otevřít scénář** reloads the original assumptions of a financial independence goal and projects forward from today. Portfolio value follows current market prices. Calendar-year time-weighted return uses percentages and expresses differences in percentage points. Own contributions are estimated from portfolio performance records. Average monthly dividend income uses net payments over the last 12 complete calendar months, including months with no payments.

## Watchlists and stock research

Deploy the research queries together with [OpenAPI](openapi.yaml). They require a user token with the existing `portfolio:read` scope. Main validates the stock UUID and response fields, limits the fundamentals matrix to 16 MiB and other research responses to 4 MiB, and keeps no persistent research cache. A change of account closes the detail view and clears the lists.

**Watchlist** loads `GET /api/v1/portfolio/watchlist`. Personal entries and targets are separate from the shared catalog's watchlist flag. Matching follows the web's exchange aliases, ticker and target currency. An exact single match pre-fills the comparison. With several matches, choose a quote explicitly. Manual prices stay in the current view. The percentage is the change from the selected price to the target.

**Valuace** loads `GET /api/v1/portfolio/valuations` for stocks enabled for valuation. The backend uses the web's model consensus, analyst estimates, dividend safety score and margin calculation. Only the authenticated user's latest AI price can contribute. Incompatible currencies are excluded from the blended price. The percentage is relative to the current quote. The stock detail chart compares that quote with the arithmetic model mean, consensus, available model prices, analyst estimates and the personal AI estimate in the same currency.

**Fundamenty** loads `GET /api/v1/portfolio/valuations/fundamentals` on demand. The backend supplies the same metric groups as the web comparison. Monetary columns sort by the CZK equivalent, with missing conversions last. The original amount is still visible in the original currency view.

**Detail akcie** opens from holdings, expanded sales, watchlist quotes and valuations. `GET /api/v1/portfolio/stocks/{id}/research` returns the user's open share count, a year of price history, up to eight company dividend events, individual valuation models and up to five recent analyses linked to the stock and owned by the user. Choose a range from the last two quotes to a year, inspect the high and low, and toggle open purchase markers or the volume-weighted average purchase price. The return panel combines open-position price gains with recorded net dividends for the stock. It omits the combined result when dividend and quote currencies differ. The desktop displays selected result fields as plain text. It cannot start a run or retrieve prompts, raw model output or other companies' results through this view.

## AI analyses

**AI analýzy** uses the existing user token with `portfolio:read`. Deploy the two GET routes in [OpenAPI](openapi.yaml) with the desktop update. The history at `/api/v1/portfolio/ai-analyses?page=1` returns the user's runs, newest first, ten per page. The optional `type` and `search` filters apply before pagination. Search matches names and tickers across history. Pending runs appear in history and cannot be opened.

The page opens the first completed run on the selected page through `/api/v1/portfolio/ai-analyses/{id}`. The user can read saved summaries, filter the run's companies by group, ticker, name or AI suggestion, and expand each result. Recommendation counts act as filters. Short summaries appear alongside the history entry and individual company results when available. Market and daily summaries can have no company results. Generating and importing analyses remain web operations. Prompts, input snapshots and raw model responses stay on the server.

The desktop groups purchases and additions first, followed by holds, monitoring and other suggestions, then sales. Tickers sort naturally within each group. The analysis and stock detail views use the price and forward annual dividend yield saved for that company at analysis time. Yield colors compare positive yields across the full run, even when filtered. The saved margin of safety is relative to the AI fair value. Older servers and analyses can omit these figures.

## AI investment plans

**AI investiční plány** uses the existing user token with `portfolio:read`. Deploy both GET routes in [OpenAPI](openapi.yaml) with the desktop update. The list at `/api/v1/portfolio/investment-plans?page=1` shows ten plans per page, newest first. Ownership follows the reference analysis. Pending plans show their original budget and creation date. Refresh the list after processing a plan on the web.

Only completed plans open through `/api/v1/portfolio/investment-plans/{id}`. The view shows the saved decision, cash reserve, suggested purchases, portfolio impact, risks and alternatives. Prices, currency conversions and portfolio weights reflect the original analysis. An existing stock can open its current research separately. The desktop cannot generate or import plans. Prompts, input snapshots and raw model responses stay on the server.

## Finance

Finance reads the signed-in user's data under `/api/v1/finance`. All reports require a separate `finance:read` grant. The application loads each report on demand and keeps it in memory for the current account.

- **Přehled výdajů** uses `/expenses?year=2026` with an optional `month`. The settlement date selects the period. Investments, accounts and category totals retain the signed amounts. Compare monthly spending with the previous year, include investments in the chart and review category changes. Account, tag and text filters narrow the payment breakdown only. Dividend income uses the ex-date and is unavailable if an exchange rate is missing.
- **Příjmy z práce** uses `/work-income?year=2026`. The current month remains visible while browsing another year. The five nearby milestones and full table use CZK 90,000 to 145,000 in steps of 5,000 plus the active monthly income goal. Exclude individual working days or try a custom amount, daily hours or total monthly hours locally. Czech holidays and weekends are excluded. Compare earnings or hours with the same period of the previous year. Estimates leave saved goals unchanged.
- **Pracovní přehledy** uses `/work-reports?page=1` and `/work-reports/{id}`. The detail includes sanitized project entries and the saved standup outline. Opening it does not contact Harvest, GitLab or an AI service.
- **Finanční nezávislost** also requires `portfolio:read`. `GET /independence` supplies portfolio value, 12 complete months of expenses and contributions, and return assumptions. An optional `goalId` loads the owner’s saved scenario. `POST /independence` previews the scenario with the web calculator, including the projected target date and comparisons at 3%, 3.5% and 4%. The read-only POST keeps inputs out of the URL. After changing inputs, choose **Přepočítat** before saving a goal.
- **Daně a odvody** uses `/taxes?year=2026`. The last completed snapshot has its own dates and remains visible if a newer job is pending or failed. Use the web application to edit tax inputs or request a new calculation.

## Recording portfolio changes

Write operations under `/api/v1/portfolio` require a user token with `portfolio:write`. They update records in the tracker only. There is no connection to a brokerage trading system.

- **Cíle portfolia** uses `portfolio.saveGoal(input)` to create a goal with `POST /goals` or edit it with `PUT /goals/{id}`. **Vytvořit cíl ze scénáře** pre-fills a portfolio value target and its date when reached within the horizon. Only creation can attach a scenario. Editing preserves the type and original assumptions.
- **Portu → Aktualizovat hodnotu** posts to `/portu/values`. Choose whether to update the current balance along with the historical value. Replacing an existing entry requires confirmation and the previously displayed amounts. The server rejects stale data.
- **Akcie a pozice → Přidat pozici** loads the stock catalogue and active personal broker accounts from `GET /stocks/order-options` with `portfolio:read`. It posts the purchase to `/stocks/purchases`. The default broker total is the number of shares times the unit price in the trading currency. Enter the actual broker amount and currency separately when they differ.
- **Akcie a pozice → Uzavřít** posts the sale of one full purchase lot to `/stocks/sales`. The price is per share in the trading currency. Broker proceeds must use the purchase's settlement currency.
- **Watchlist → Můj seznam** adds personal entries with `POST /watchlist` and uses `PUT` or `DELETE /watchlist/{id}` for existing entries. A target requires a currency. Clear the price to remove the target. Adding a shared quote pre-fills the personal form and leaves the shared catalog unchanged.
- **Dividendy → Predikce** creates a scenario with `POST /dividends/forecasts` and updates the trend with `PUT /dividends/forecasts/{id}`. Select the yearly default for the calendar or request recalculation of a single scenario or all active scenarios (current and future years).
- **Predikce → Podle společností → Upravit odhad** replaces the per-share estimates with `PUT /dividends/forecasts/{id}/estimates/{recordId}`. Regular values cover one payment. Special values cover the year. Empty fields allow the server to calculate the corresponding amounts. Zero is an explicit override.

Creating a dividend scenario or changing its trend or estimates queues recalculation after persistence. The desktop checks for completion for a limited time. Use **Obnovit** to check later. If dispatch fails after saving, retry **Přepočítat** on the saved scenario. These operations use the existing `portfolio:write` permission. Deploy the updated API and OpenAPI together before updating the client.

Main validates each payload and serializes writes with session changes. It never automatically retries a write. If confirmation is lost, check the refreshed portfolio before making another entry. Separate purchases with identical details are distinct records.

### Upgrading an existing desktop registration

Deploy the backend and [OpenAPI contract](openapi.yaml) first. If the public desktop client does not yet allow all four scopes below, update its scope allowlist on that server. For the bundled internal client, the command is

```bash
bin/console oauth:client:scopes 16ed2d5cc4b880ca0d45a3262e02c61d71a194b9 --scope=portfolio:read --scope=market:read --scope=finance:read --scope=portfolio:write
```

This command replaces the entire allowlist. A change revokes the client's existing tokens. Sign in again to approve the additional access. Until the registration permits all four scopes, authorization of the new build will fail.

## React and shadcn conventions

The UI uses React, Tailwind 4, shadcn/ui's Radix-based `new-york` components, and Lucide icons. The generated Button, Card, and Badge live in this repository: they are editable source, not a remote theme service. Radix supplies interaction/accessibility primitives, Tailwind supplies styling utilities, and the local components combine them into the visual controls.

Use semantic tokens from `styles.css` for colors, borders, and radii. Application composition belongs outside `components/ui/`. Renderer imports use `@/` aliases; shared class merging lives in `@/lib/utils`. Do not mix Base UI variants into the current Radix setup.

For a new component, run the shadcn CLI from `clients/desktop/`. The initial components were generated with shadcn 4.21.4:

```bash
cd clients/desktop
npx shadcn@4.21.4 add dialog
```

Review generated source, dependency changes, imports, and accessibility before using it. Keep class merging through the existing local helper rather than adding another equivalent utility. Renderer-only packages belong in `devDependencies` because Vite bundles them; reserve `dependencies` for external main-process runtime imports. Run the desktop checks afterward.

## Build and CI isolation

- `.dockerignore` excludes the entire `clients/` tree and the desktop build script from web production images.
- The root TypeScript configuration selects only `assets/`. Web Tailwind explicitly excludes `clients/`.
- Existing web build/deploy commands keep their current meaning.
- Both GitHub Actions workflows run only on pushes to any branch, with their existing path filters. Opening or updating a pull request does not start an additional run; merging into `master` triggers checks through the resulting push.
- `.github/workflows/app-check.yaml` ignores client-only changes.
- `.github/workflows/desktop-check.yaml` runs desktop lint, formatting, type checks, unit tests, and native smoke tests on macOS arm64. It compiles the application only to prepare it for the smoke tests. Changes to the OpenAPI contract also trigger it.
- Compiled desktop output and smoke-test files stay on the temporary runner disk. Only the npm download cache is persisted between runs; the workflow uploads no build or test artifacts.
- Application and ZIP packaging runs locally through `./build-desktop.sh` for personal macOS use. GitHub Actions does not package or publish the application.

## OAuth2 connection and login

Public connection settings live in [connection.json](../clients/desktop/src/main/auth/connection.json) and are validated and bundled into main. The configured server is `http://my-new-portfolio-tracker.internal`, with public client ID `16ed2d5cc4b880ca0d45a3262e02c61d71a194b9` and scopes `portfolio:read market:read finance:read portfolio:write`. That client is registered as “My Portfolio Desktop (internal)”. See [upgrading an existing desktop registration](#upgrading-an-existing-desktop-registration) for the full scope list.

`allowInsecureHttp: true` explicitly enables the requested LAN deployment. HTTPS remains the normal configuration requirement when that option is false. HTTP does not encrypt traffic, even within a LAN; it is an explicit choice for this installation. No global certificate validation or Electron security settings are disabled.

To target another environment, edit the public connection file, register a separate public client there, and restart development or rebuild the application. The server URL may include a deployment subdirectory. Endpoint paths are derived from it; the renderer cannot override them. No client secret, password, signing key or token belongs in this file or a `VITE_*` variable. Follow the [server registration instructions](../.agents/skills/oauth2-server/references/client-setup.md) and [OpenAPI contract](openapi.yaml).

Click **Přihlásit se** in the overview or settings. The default browser opens the server's login and consent page. Enter the existing account credentials there. Main generates independent random `state` and PKCE verifier values, opens a temporary listener on `127.0.0.1` with a free port, and exchanges the returned code using S256 PKCE. The registered callback is `http://127.0.0.1:8000/oauth/callback`; the server allows a different loopback port while requiring the same host and path. The callback checks host, path, method, state and duplicate parameters, then closes after completion, cancellation or five minutes.

After exchanging the code, main calls `GET /api/v1/me` and shares only the account ID, name, username and session status with React. This server uses OAuth2, not OpenID Connect. Browser login remains separate from the existing web application's session.

### Session storage and refresh

- The token pair is encrypted using Electron's asynchronous `safeStorage` API. On macOS its encryption key is protected by Keychain. Ciphertext lives under `app.getPath('userData')/sessions/<connection-hash>.bin` with mode `0600`, using atomic replacement and filesystem synchronization. There is no plaintext fallback.
- The connection hash includes the normalized server URL, client ID and scopes, so switching environments cannot reuse another environment's tokens. A single-instance lock prevents two processes sharing the same profile from rotating its refresh token concurrently.
- Startup restores the session and verifies the user. Main serializes session operations, refreshes shortly before expiry and revalidates after macOS resumes from sleep. Reads can refresh and retry once after a rejected access token. Writes require a new explicit submission.
- Refresh tokens rotate. Before making the refresh request, main durably removes the previous saved token. If the process stops or the response is uncertain, the next attempt requires browser login instead of replaying an already consumed token and revoking its authorization family. A successfully returned replacement is saved atomically.
- An offline user lookup can be retried while keeping an unexpired session. An uncertain refresh requires a new login. The server's fixed 30-day authorization-family limit still applies.
- Logout first removes local credentials, then revokes the server authorization family. If the server is unreachable, the UI explicitly reports that local logout succeeded but remote revocation could not be confirmed. A local deletion failure is shown as an error.

macOS may request Keychain access on first use. A consistently signed distribution build is needed to avoid repeated permission prompts across application updates; the current local ad-hoc package is still intended for development. See [Electron safeStorage](https://www.electronjs.org/docs/latest/api/safe-storage).

Unit tests cover configuration isolation, PKCE/callback validation, token HTTP contracts, encrypted storage, cancellation races, refresh serialization, replay prevention, queued retries after logout and logout failures. Native smoke testing through PhpStorm uses isolated profiles without production credentials. For manual verification, sign in through the browser, confirm the account and dashboard, restart the application to verify session restoration, and sign out. Real account and Keychain persistence checks are deliberately outside the automated suite.

iOS will use Swift/SwiftUI, system web authentication, and Keychain with a separate OAuth client registration. Its actual Xcode project and Codex skill should be introduced with the first iOS implementation task.

## Codex guidance

Repository-wide boundaries and the authoritative validation matrix remain in [AGENTS.md](../AGENTS.md). Skills stay together in `.agents/skills/` and are loaded by task:

- [desktop-electron](../.agents/skills/desktop-electron/SKILL.md) — main/preload boundaries and native behavior.
- [desktop-react-ui](../.agents/skills/desktop-react-ui/SKILL.md) — React, shadcn, themes, and browser inspection.
- [desktop-build](../.agents/skills/desktop-build/SKILL.md) — dependencies, packaging, CI, and web isolation.

Existing web/PHP skills remain scoped to their application. The [project overview](../.agents/skills/project-overview/SKILL.md) routes cross-application work to the relevant guidance.
