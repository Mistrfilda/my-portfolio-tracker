import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import {
	_electron as electron,
	expect,
	test,
	type ElectronApplication,
} from '@playwright/test';
import { dashboardFixture, goals } from '../fixtures/dashboard';
import type { DashboardSnapshot } from '../../src/shared/dashboard';

test('renders the dashboard, refresh errors, empty data and logout in an isolated profile', async () => {
	const userData = await mkdtemp(join(tmpdir(), 'portfolio-dashboard-test-'));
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
		// macOS can constrain the native window to the runner's display.
		await page.setViewportSize({ width: 1280, height: 820 });
		const errors: string[] = [];
		page.on('pageerror', (error) => errors.push(error.message));
		await expect(
			page.getByRole('button', { name: 'Přihlásit se', exact: true }),
		).toBeVisible();
		// Replace responses only in the isolated test process. Production never has a fixture path.
		const initial = dashboardFixture();
		initial.goals = {
			issue: null,
			data: [
				...goals,
				{
					...goals[2]!,
					id: 'contributions',
					type: 'own_contributions',
					targetValue: 20000,
					currentValue: 23000,
					completionPercent: 115,
					remainingAmount: -3000,
				},
				{
					...goals[1]!,
					id: 'performance',
					type: 'annual_performance',
					unit: 'percent',
					targetValue: 5,
					currentValue: -0.021,
					remainingAmount: 5.021,
					completionPercent: -0.42,
				},
				{
					...goals[0]!,
					id: 'portfolio',
					type: 'portfolio_value',
					targetValue: 2000000,
					currentValue: 1600000,
					completionPercent: 60,
					remainingAmount: 400000,
				},
				{
					...goals[1]!,
					id: 'income',
					type: 'total_income',
					targetValue: 900000,
					currentValue: 720000,
					completionPercent: 80,
					remainingAmount: 180000,
				},
			],
		};
		await application.evaluate(({ ipcMain, BrowserWindow }, snapshot) => {
			const state = {
				revision: 100,
				status: 'signed-in',
				user: { id: 'fixture-user', name: 'Test Investor', username: 'test' },
				issue: null,
				connection: { name: 'Test', serverUrl: 'https://example.test' },
			};
			ipcMain.removeHandler('session:get');
			ipcMain.handle('session:get', () => state);
			ipcMain.removeHandler('dashboard:get');
			ipcMain.handle(
				'dashboard:get',
				() =>
					new Promise((resolve) => {
						Reflect.set(globalThis, 'resolveTestDashboard', () =>
							resolve(snapshot),
						);
					}),
			);
			BrowserWindow.getAllWindows()[0]!.webContents.send(
				'session:changed',
				state,
			);
		}, initial);
		await expect(page.getByText('Načítám vaše portfolio…')).toBeVisible();
		await expect
			.poll(() =>
				application!.evaluate(() =>
					Reflect.has(globalThis, 'resolveTestDashboard'),
				),
			)
			.toBe(true);
		await application.evaluate(() =>
			Reflect.get(globalThis, 'resolveTestDashboard')(),
		);
		await expect(
			page.getByRole('heading', { name: 'Přehled portfolia' }),
		).toBeVisible();
		await expect(
			page.getByRole('heading', { name: 'Složení portfolia' }),
		).toBeVisible();
		await expect(page.getByText('+21,25 %', { exact: true })).toBeVisible();
		await expect(
			page.getByText('Nedostatek dat pro výpočet', { exact: true }),
		).toBeVisible();
		await expect(page.getByText('106,25 US$', { exact: true })).toBeVisible();
		await expect(
			page.getByRole('heading', { name: 'Aktuální cíle portfolia' }),
		).toBeVisible();
		await expect(
			page.getByRole('heading', { name: 'Roční cíle', exact: true }),
		).toBeVisible();
		await expect(
			page.getByRole('heading', { name: 'Měsíční cíle', exact: true }),
		).toBeVisible();
		await expect(
			page.getByRole('progressbar', { name: /Investovaná částka/ }),
		).toHaveAttribute('aria-valuenow', '42.5');
		const dashboardGoals = page.locator('#portfolio-goals');
		await expect(dashboardGoals.getByRole('heading', { level: 3 })).toHaveText([
			'Měsíční cíle',
			'Roční cíle',
		]);
		const dividends = dashboardGoals.getByRole('progressbar', {
			name: /Čisté dividendy/,
		});
		await expect(dividends).toHaveAttribute('aria-valuenow', '100');
		await expect(dividends).toHaveAttribute(
			'aria-valuetext',
			/Aktuálně 25\s075\sKč, start 0\sKč, cíl 20\s000\sKč/,
		);
		await expect(
			dashboardGoals.getByText('Nad cílem', { exact: true }),
		).toHaveCount(2);
		await expect(
			dashboardGoals.getByText('5 075 Kč', { exact: true }),
		).toBeVisible();
		await expect(
			dashboardGoals.getByText('25 z 31 dní', { exact: true }),
		).toBeVisible();
		const twr = dashboardGoals.getByRole('progressbar', {
			name: /Výkonnost portfolia \(TWR\)/,
		});
		await expect(twr).toHaveAttribute('aria-valuenow', '0');
		await expect(twr).toHaveAttribute(
			'aria-valuetext',
			'Aktuálně -0,02 %, start 0,00 %, cíl 5,00 %',
		);
		await expect(dashboardGoals.getByText('5,02 p. b.')).toBeVisible();
		const widths = await dashboardGoals
			.getByRole('progressbar')
			.evaluateAll((elements) =>
				elements.map((element) => element.clientWidth),
			);
		expect(Math.max(...widths) - Math.min(...widths)).toBeLessThanOrEqual(1);
		await dashboardGoals.screenshot({
			path: test.info().outputPath('dashboard-goals.png'),
			animations: 'disabled',
			scale: 'css',
		});
		await expect(page.getByText('Poslední stažení cen')).toBeVisible();
		const graph = page.getByRole('img', { name: /Vývoj hodnoty portfolia/ });
		await expect(graph).toBeVisible();
		await page.locator('main').evaluate((element) => {
			element.scrollTop = 0;
		});
		await page.screenshot({
			path: test.info().outputPath('dashboard-light.png'),
			scale: 'css',
			animations: 'disabled',
		});
		const stocks = page.getByRole('link', { name: /^Akcie .*82,5\s%/ });
		await expect(stocks).toHaveAttribute('href', '/stocks');
		const chartWidth = async () => {
			const available = await graph.evaluate(
				(canvas) => canvas.parentElement!.clientWidth,
			);
			expect(available).toBeGreaterThan(0);
			await expect
				.poll(() => graph.evaluate((canvas) => canvas.clientWidth))
				.toBe(available);
			return available;
		};
		const checkAllocationToggle = async (layout: 'split' | 'stacked') => {
			const width = await chartWidth();
			await page
				.getByRole('button', { name: 'Skrýt Složení portfolia' })
				.click();
			await expect(stocks).toBeHidden();
			const collapsedWidth = await chartWidth();
			if (layout === 'split') expect(collapsedWidth).toBeGreaterThan(width);
			else expect(collapsedWidth).toBe(width);
			await page
				.getByRole('button', { name: 'Zobrazit Složení portfolia' })
				.click();
			await expect(stocks).toBeVisible();
			expect(await chartWidth()).toBe(width);
		};
		await checkAllocationToggle('split');
		const detail = page.getByRole('button', { name: 'Detail cílů' });
		await expect(detail).toHaveAttribute('aria-expanded', 'false');
		await detail.click();
		await expect(page.getByText('1 500 000 Kč', { exact: true })).toBeVisible();
		await expect(
			dashboardGoals
				.getByRole('article')
				.filter({ hasText: 'Investovaná částka' })
				.getByRole('link', { name: 'Vývoj cíle' }),
		).toHaveAttribute('href', '/goals?year=2026&goal=goal-invested');
		await page.getByRole('button', { name: 'Skrýt detail' }).click();
		const period = page.getByRole('group', { name: 'Období výkonnosti akcií' });
		await period.getByRole('button', { name: '7 dní' }).click();
		await expect(page.getByText('Nejlepší změna za 7 dní')).toBeVisible();
		await period.getByRole('button', { name: '30 dní' }).click();
		await expect(page.getByText('Nejlepší změna za 30 dní')).toBeVisible();
		await period.getByRole('button', { name: '1 den' }).click();

		await expect(
			page.getByRole('button', { name: '1R', exact: true }),
		).toHaveAttribute('aria-pressed', 'true');
		await expect(page.getByText('TWR +11,42 %')).toBeVisible();
		await graph.scrollIntoViewIfNeeded();
		await page.screenshot({
			path: test.info().outputPath('history.png'),
			scale: 'css',
		});
		await page.getByRole('button', { name: '1T', exact: true }).click();
		await expect(page.getByText('TWR —')).toBeVisible();
		await expect(page.getByText('+11 500 Kč', { exact: true })).toBeVisible();
		await page.getByRole('button', { name: 'Skrýt Výnosy od začátku' }).click();
		await expect(page.getByText('MWR', { exact: true })).toBeHidden();
		await page
			.getByRole('button', { name: 'Zobrazit Výnosy od začátku' })
			.click();
		await expect(page.getByText('MWR', { exact: true })).toBeVisible();
		await expect(page.getByText('+40,5 %', { exact: true })).toBeVisible();
		await page.getByRole('button', { name: 'Před rokem' }).click();
		await expect(page.getByText('1,2750 €', { exact: true })).toBeVisible();
		await expect(page.getByText('106,25 US$', { exact: true })).toBeHidden();
		await page.getByRole('button', { name: 'Poslední a oznámené' }).click();
		await expect(page.getByText('GBP / USD')).toBeHidden();
		await page.getByText(/Další měnové páry/).click();
		await expect(page.getByText('GBP / USD')).toBeVisible();

		const performance = page.getByRole('heading', {
			name: 'Výkonnost portfolia',
			exact: true,
		});
		await performance.scrollIntoViewIfNeeded();
		await expect(page.getByRole('button', { name: /Lis 2026/ })).toBeDisabled();
		await page.getByRole('button', { name: /Srp 2026/ }).click();
		await expect(page.getByRole('heading', { name: 'Srp 2026' })).toBeVisible();
		await page
			.getByRole('group', { name: 'Metrika' })
			.getByRole('button', { name: 'Zisk' })
			.click();
		await expect(
			page.getByRole('button', { name: /Srp 2026 · -27,5/ }),
		).toHaveAttribute('aria-pressed', 'true');
		await page.getByRole('button', { name: 'Graf', exact: true }).click();
		await page
			.getByRole('combobox', { name: 'Vybraný rok' })
			.selectOption('2025');
		await expect(page.getByRole('heading', { name: 'Pro 2025' })).toBeVisible();
		await page.getByRole('button', { name: 'Roční karty' }).click();
		await expect(page.getByRole('heading', { name: 'Rok 2026' })).toBeVisible();
		await expect(page.getByRole('heading', { name: 'Rok 2025' })).toBeVisible();

		await page.getByRole('link', { name: 'Nastavení', exact: true }).click();
		await page.getByRole('button', { name: 'Tmavý', exact: true }).click();
		const respond = async (snapshot: DashboardSnapshot) => {
			await application!.evaluate(({ ipcMain }, next) => {
				ipcMain.removeHandler('dashboard:get');
				ipcMain.handle('dashboard:get', () => next);
			}, snapshot);
		};
		await respond(dashboardFixture());
		await page.getByRole('link', { name: 'Přehled', exact: true }).click();
		await expect(
			page.getByRole('button', { name: 'Obnovit', exact: true }),
		).toBeEnabled();
		await expect(graph).toBeVisible();
		await page.screenshot({
			path: test.info().outputPath('dashboard-dark.png'),
			scale: 'css',
			animations: 'disabled',
		});
		await page.locator('main').evaluate((element) => {
			element.scrollTop = 850;
		});
		await page.screenshot({
			path: test.info().outputPath('dashboard-details.png'),
		});
		await performance.scrollIntoViewIfNeeded();
		await page.screenshot({
			path: test.info().outputPath('performance-dark.png'),
		});

		const failed = { data: null, issue: 'network' } as const;
		await respond({
			summary: failed,
			history: failed,
			dividends: failed,
			lastYear: failed,
			rates: failed,
			goals: failed,
		});
		await page.getByRole('button', { name: 'Obnovit', exact: true }).click();
		await expect(page.getByText(/Zobrazená data pocházejí/)).toHaveCount(5);
		await expect(graph).toBeVisible();
		await expect(page.getByRole('progressbar')).toHaveCount(3);
		await expect(
			page.getByRole('heading', { name: 'Složení portfolia' }),
		).toBeVisible();
		await respond(dashboardFixture());
		await page.getByRole('button', { name: 'Obnovit', exact: true }).click();
		await expect(page.getByRole('alert')).toHaveCount(0);

		await page.setViewportSize({ width: 920, height: 640 });
		// clientWidth excludes classic scrollbars, whose presence depends on macOS settings.
		await expect.poll(() => page.evaluate(() => window.innerWidth)).toBe(920);
		expect(
			await page
				.locator('main')
				.evaluate((element) => element.scrollWidth <= element.clientWidth),
		).toBe(true);
		await page.locator('main').evaluate((element) => {
			element.scrollTop = 0;
		});
		await expect
			.poll(() =>
				graph.evaluate(
					(canvas) =>
						canvas.getBoundingClientRect().bottom <= window.innerHeight,
				),
			)
			.toBe(true);
		await page.screenshot({
			path: test.info().outputPath('dashboard-small.png'),
			scale: 'css',
		});
		await graph.scrollIntoViewIfNeeded();
		await checkAllocationToggle('stacked');
		await performance.scrollIntoViewIfNeeded();
		await expect(page.getByRole('button', { name: /Říj 2026/ })).toBeVisible();
		await expect(page.getByRole('button', { name: /Pro 2025/ })).toBeHidden();
		await page
			.getByRole('group', { name: 'Metrika' })
			.getByRole('button', { name: 'Dividendy' })
			.click();
		await page
			.getByRole('combobox', { name: 'Vybraný rok' })
			.selectOption('2025');
		await expect(
			page.getByRole('button', { name: /Pro 2025/ }),
		).toHaveAttribute('aria-pressed', 'true');
		await page.locator('main').evaluate((element) => {
			element.scrollTop = element.scrollHeight;
		});
		await page.screenshot({
			path: test.info().outputPath('performance-small.png'),
			scale: 'css',
		});

		const empty = dashboardFixture();
		const zero = {
			investedAmount: 0,
			currentValue: 0,
			profit: 0,
			profitPercent: 0,
		};
		empty.summary.data = {
			...empty.summary.data!,
			total: zero,
			crypto: zero,
			portu: zero,
			stocks: {
				amounts: zero,
				byTradingCurrency: [],
				closedPositionsProfitIncludingDividends: 0,
			},
			dividends: { byYear: [], remainingForecast: null },
			stockMovers: { best: [], worst: [] },
			performance: null,
		};
		empty.dividends = { data: [], issue: null };
		empty.history = {
			data: {
				yearReturnPercent: null,
				monthReturnPercent: null,
				ranges: [],
				periods: [],
			},
			issue: null,
		};
		empty.goals = { data: [], issue: null };
		await respond(empty);
		await page.getByRole('button', { name: 'Obnovit', exact: true }).click();
		await expect(
			page.getByText(/V portfoliu zatím nejsou žádné otevřené investice/),
		).toBeVisible();
		await expect(
			page.getByText('Zatím nemáte žádné dividendové záznamy.'),
		).toBeVisible();
		await expect(
			page.getByText(/Pro výpočet výkonnosti zatím není dostatek/),
		).toBeVisible();
		await expect(
			page.getByText('Zatím nemáte žádné aktivní cíle portfolia.'),
		).toBeVisible();
		await expect(page.getByRole('progressbar')).toHaveCount(0);
		await expect(graph).toHaveCount(0);
		await expect(performance).toHaveCount(0);
		await page.getByRole('link', { name: 'Nastavení', exact: true }).click();
		await respond({ ...empty, goals: failed });
		await page.getByRole('link', { name: 'Přehled', exact: true }).click();
		await expect(page.getByRole('alert')).toHaveCount(1);
		await expect(
			page.getByText('Zatím nemáte žádné aktivní cíle portfolia.'),
		).toHaveCount(0);
		await respond({
			...dashboardFixture(),
			history: { data: null, issue: 'server' },
		});
		await page.getByRole('button', { name: 'Obnovit', exact: true }).click();
		await expect(page.getByRole('alert')).toContainText('Historie portfolia');
		await expect(page.getByText('+21,25 %', { exact: true })).toBeVisible();
		await expect(graph).toHaveCount(0);
		await respond(dashboardFixture());
		await page.getByRole('button', { name: 'Obnovit', exact: true }).click();
		await expect(graph).toBeVisible();
		await expect(page.getByRole('progressbar')).toHaveCount(3);

		// A real lifecycle notification must immediately remove all personal data.
		await application.evaluate(({ BrowserWindow }) => {
			BrowserWindow.getAllWindows()[0]!.webContents.send('session:changed', {
				revision: 101,
				status: 'signed-out',
				user: null,
				issue: null,
				connection: { name: 'Test', serverUrl: 'https://example.test' },
			});
		});
		await expect(
			page.getByRole('button', { name: 'Přihlásit se', exact: true }),
		).toBeVisible();
		await expect(
			page.getByRole('heading', { name: 'Složení portfolia' }),
		).toHaveCount(0);
		await expect(
			page.getByRole('heading', { name: 'Aktuální cíle portfolia' }),
		).toHaveCount(0);
		expect(errors).toEqual([]);
	} finally {
		try {
			await application?.close();
		} finally {
			await rm(userData, { recursive: true, force: true });
		}
	}
});
