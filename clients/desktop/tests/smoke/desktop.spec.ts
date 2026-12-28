import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { defaultConnection } from '../../src/main/auth/config';
import {
	_electron as electron,
	expect,
	test,
	type ElectronApplication,
} from '@playwright/test';

test('isolates Node, saves appearance, and starts and cancels PKCE login', async () => {
	const userData = await mkdtemp(join(tmpdir(), 'portfolio-desktop-test-'));
	const executablePath = process.env.DESKTOP_EXECUTABLE;
	let application: ElectronApplication | undefined;
	try {
		application = await electron.launch({
			...(executablePath ? { executablePath } : {}),
			args: [
				...(executablePath ? [] : [resolve('.')]),
				'--user-data-dir=' + userData,
			],
		});
		const page = await application.firstWindow();
		const errors: string[] = [];
		page.on('pageerror', (error) => errors.push(error.message));
		await expect(
			page.getByRole('heading', { name: 'Vítejte v My Portfolio.' }),
		).toBeVisible();

		const info = await page.evaluate(async () => {
			const bridge = window.desktop;
			if (!bridge) {
				throw new Error('The desktop preload bridge is unavailable.');
			}
			return {
				app: await bridge.getAppInfo(),
				hasNode:
					Reflect.has(window, 'require') || Reflect.has(window, 'process'),
				bridgeKeys: Object.keys(bridge),
			};
		});
		expect(info.app.version).toMatch(/^\d+\.\d+\.\d+/);
		expect(info.hasNode).toBe(false);
		expect(info.bridgeKeys).toEqual([
			'getAppInfo',
			'dashboard',
			'stocks',
			'reports',
			'portfolio',
			'notifications',
			'session',
		]);
		expect(
			await page.evaluate(() => window.desktop!.notifications.getSettings()),
		).toMatchObject({ enabled: false, deliveryFailed: false });
		expect(
			await page.evaluate(() => window.desktop!.notifications.takeTarget()),
		).toBeNull();
		await expect(
			page.evaluate(() =>
				window.desktop!.notifications.setEnabled('true' as unknown as boolean),
			),
		).rejects.toThrow();
		expect(await page.evaluate(() => window.desktop!.stocks.get())).toEqual({
			data: null,
			issue: 'session',
		});
		expect(
			await page.evaluate(() =>
				window.desktop!.reports.closed(null, 'closing'),
			),
		).toEqual({ data: null, issue: 'session' });
		expect(
			await page.evaluate(() =>
				window.desktop!.reports.dividends(null, 'paymentDate'),
			),
		).toEqual({ data: null, issue: 'session' });
		await expect(
			page.evaluate(() => window.desktop!.reports.closed(1.5, 'closing')),
		).rejects.toThrow();
		await expect(
			page.evaluate(() => window.desktop!.reports.research('../watchlist')),
		).rejects.toThrow();
		await expect(
			page.evaluate(() => window.desktop!.reports.goalOverview(2025.5)),
		).rejects.toThrow();
		await expect(
			page.evaluate(() =>
				window.desktop!.reports.cryptoClosed('invalid' as 'closing'),
			),
		).rejects.toThrow();
		await expect(
			page.evaluate(() => window.desktop!.reports.periodReports(0)),
		).rejects.toThrow();
		await expect(
			page.evaluate(() => window.desktop!.reports.periodReport('../other')),
		).rejects.toThrow();
		await expect(
			page.evaluate(() =>
				window.desktop!.reports.aiAnalyses(1, 'unknown' as 'all'),
			),
		).rejects.toThrow();
		await expect(
			page.evaluate(() => window.desktop!.reports.aiAnalysis('../other')),
		).rejects.toThrow();
		await expect(
			page.evaluate(() => window.desktop!.reports.investmentPlans(0)),
		).rejects.toThrow();
		await expect(
			page.evaluate(() => window.desktop!.reports.investmentPlan('../other')),
		).rejects.toThrow();
		const reads = await page.evaluate(() =>
			Promise.all([
				window.desktop!.reports.statistics(),
				window.desktop!.reports.systemOverview(),
				window.desktop!.reports.periodReports(1),
				window.desktop!.reports.periodReport(
					'00000000-0000-4000-8000-000000000001',
				),
				window.desktop!.reports.aiAnalyses(1, 'all'),
				window.desktop!.reports.aiAnalysis(
					'00000000-0000-4000-8000-000000000001',
				),
				window.desktop!.reports.investmentPlans(1),
				window.desktop!.reports.investmentPlan(
					'00000000-0000-4000-8000-000000000001',
				),
				window.desktop!.reports.crypto(),
				window.desktop!.reports.cryptoClosed('closing'),
				window.desktop!.reports.portu(),
				window.desktop!.reports.goalOverview(null),
				window.desktop!.reports.watchlist(),
				window.desktop!.reports.valuations(),
				window.desktop!.reports.research(
					'00000000-0000-4000-8000-000000000001',
				),
			]),
		);
		for (const result of reads)
			expect(result).toEqual({ data: null, issue: 'session' });
		expect(
			await page.evaluate(() => window.desktop!.dashboard.get()),
		).toMatchObject({
			summary: { data: null, issue: 'session' },
		});

		const rendererProcesses = await application.evaluate(({ app }) =>
			app
				.getAppMetrics()
				.filter((metric) => metric.type === 'Tab')
				.map((metric) => metric.sandboxed),
		);
		expect(rendererProcesses).not.toHaveLength(0);
		expect(rendererProcesses.every((sandboxed) => sandboxed === true)).toBe(
			true,
		);

		await page.getByRole('link', { name: 'Upravit vzhled' }).click();
		await expect(
			page.getByRole('heading', { name: 'Nastavení', exact: true }),
		).toBeVisible();
		await expect(page.getByText('Verze ' + info.app.version)).toBeVisible();
		await page.getByRole('button', { name: 'Sbalit navigaci' }).click();
		await page.getByRole('button', { name: 'Tmavý', exact: true }).click();
		await expect(page.locator('html')).toHaveClass('dark');
		await page.reload();
		await expect(
			page.getByRole('heading', { name: 'Vítejte v My Portfolio.' }),
		).toBeVisible();
		await expect(page.locator('html')).toHaveClass('dark');
		const expand = page.getByRole('button', { name: 'Rozbalit navigaci' });
		await expect(expand).toHaveAttribute('aria-expanded', 'false');
		const navigation = page.getByRole('navigation');
		await navigation.getByRole('link', { name: 'Nastavení' }).click();
		await expect(
			page.getByRole('button', { name: 'Tmavý', exact: true }),
		).toHaveAttribute('aria-pressed', 'true');
		await navigation
			.getByRole('link', { name: 'Přehled', exact: true })
			.click();
		await expand.click();
		await expect(
			page.getByRole('button', { name: 'Sbalit navigaci' }),
		).toHaveAttribute('aria-expanded', 'true');
		expect(errors).toEqual([]);

		// Intercept only the OS browser opener in this isolated test process.
		// No real account, browser profile or Keychain credential is used.
		await application.evaluate(({ shell }) => {
			shell.openExternal = async (url) => {
				Reflect.set(globalThis, 'testAuthorizationUrl', url);
			};
		});
		await page
			.getByRole('button', { name: 'Přihlásit se', exact: true })
			.click();
		await expect(
			page.getByRole('button', { name: 'Zrušit přihlášení' }),
		).toBeVisible();
		await expect
			.poll(() =>
				application!.evaluate(() =>
					Reflect.has(globalThis, 'testAuthorizationUrl'),
				),
			)
			.toBe(true);
		const authorization = await application.evaluate(() => {
			const url = new URL(
				String(Reflect.get(globalThis, 'testAuthorizationUrl')),
			);
			return {
				origin: url.origin,
				path: url.pathname,
				pkce: url.searchParams.get('code_challenge_method'),
				hasSecret: url.searchParams.has('client_secret'),
				callbackHost: new URL(url.searchParams.get('redirect_uri')!).hostname,
			};
		});
		expect(authorization).toEqual({
			origin: new URL(defaultConnection.authorizationUrl).origin,
			path: new URL(defaultConnection.authorizationUrl).pathname,
			pkce: 'S256',
			hasSecret: false,
			callbackHost: '127.0.0.1',
		});
		await page.getByRole('button', { name: 'Zrušit přihlášení' }).click();
		await expect(
			page.getByRole('button', { name: 'Přihlásit se', exact: true }),
		).toBeVisible();
		expect(
			await page.evaluate(
				async () => (await window.desktop!.session.getState()).status,
			),
		).toBe('signed-out');
		await page.screenshot({
			path: test.info().outputPath('desktop-account.png'),
		});

		// Keep both the macOS notification center and login items untouched.
		await application.evaluate(({ ipcMain }) => {
			const settings = {
				enabled: false,
				deliveryFailed: false,
				supported: true,
				openAtLogin: false,
				loginItemAvailable: true,
			};
			ipcMain.removeHandler('notifications:get-settings');
			ipcMain.handle('notifications:get-settings', () => settings);
			ipcMain.removeHandler('notifications:set-enabled');
			ipcMain.handle('notifications:set-enabled', (_, enabled: boolean) => {
				settings.enabled = enabled;
				settings.deliveryFailed = enabled;
				return settings;
			});
			ipcMain.removeHandler('notifications:set-open-at-login');
			ipcMain.handle(
				'notifications:set-open-at-login',
				(_, enabled: boolean) => {
					settings.openAtLogin = enabled;
					return settings;
				},
			);
		});
		await navigation.getByRole('link', { name: 'Nastavení' }).click();
		const alerts = page.getByRole('switch', { name: /Zobrazovat oznámení/ });
		const startup = page.getByRole('switch', {
			name: /Spouštět při přihlášení/,
		});
		await alerts.click();
		await expect(alerts).toBeChecked();
		await expect(page.getByRole('alert')).toContainText('Nastavení systému');
		await alerts.click();
		await expect(page.getByRole('alert')).toHaveCount(0);
		await startup.click();
		await expect(startup).toBeChecked();

		// A click can be pending before the renderer restores the session.
		await application.evaluate(({ ipcMain, BrowserWindow }) => {
			const targets = ['goals', 'portu'];
			ipcMain.removeHandler('notifications:take-target');
			ipcMain.handle(
				'notifications:take-target',
				() => targets.shift() ?? null,
			);
			BrowserWindow.getAllWindows()[0]!.webContents.send('session:changed', {
				revision: 100,
				status: 'signed-in',
				user: { id: 'fixture', name: 'Test Investor', username: 'test' },
				issue: null,
				connection: { name: 'Test', serverUrl: 'https://example.test' },
			});
		});
		await expect(
			navigation.getByRole('link', { name: 'Cíle portfolia' }),
		).toHaveAttribute('aria-current', 'page');
		await application.evaluate(({ BrowserWindow }) => {
			BrowserWindow.getAllWindows()[0]!.webContents.send(
				'notifications:navigate',
			);
		});
		await expect(
			navigation.getByRole('link', { name: 'Portu', exact: true }),
		).toHaveAttribute('aria-current', 'page');
		expect(errors).toEqual([]);
	} finally {
		try {
			await application?.close();
		} finally {
			await rm(userData, { recursive: true, force: true });
		}
	}
});
