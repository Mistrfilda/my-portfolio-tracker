import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import {
	_electron as electron,
	expect,
	test,
	type ElectronApplication,
} from '@playwright/test';
import { dashboardFixture } from '../fixtures/dashboard';
import {
	salesFixture,
	calendarFixture,
	systemOverviewFixture,
} from '../fixtures/reports';
import type {
	DividendBasis,
	ExchangeRatesMode,
} from '../../src/shared/reports';

test('explores closed sales, dividend dates and forecasts in an isolated profile', async () => {
	const userData = await mkdtemp(join(tmpdir(), 'portfolio-reports-test-'));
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
		const main = page.locator('main');
		const screenshot = async (name: string) => {
			expect(
				await main.evaluate(
					(element) => element.scrollWidth <= element.clientWidth,
				),
			).toBe(true);
			await page.screenshot({
				path: test.info().outputPath(name + '.png'),
				scale: 'css',
				animations: 'disabled',
			});
		};
		await expect(
			page.getByRole('button', { name: 'Přihlásit se', exact: true }),
		).toBeVisible();
		await application.evaluate(
			({ ipcMain, BrowserWindow }, fixtures) => {
				const state = {
					revision: 100,
					status: 'signed-in',
					user: { id: 'fixture', name: 'Test Investor', username: 'test' },
					issue: null,
					connection: { name: 'Test', serverUrl: 'https://example.test' },
				};
				for (const channel of [
					'session:get',
					'dashboard:get',
					'reports:closed',
					'reports:dividends',
					'reports:system-overview',
				])
					ipcMain.removeHandler(channel);
				ipcMain.handle('session:get', () => state);
				ipcMain.handle('dashboard:get', () => fixtures.dashboard);
				ipcMain.handle('reports:system-overview', () => ({
					data: fixtures.system,
					issue: null,
				}));
				ipcMain.handle(
					'reports:closed',
					(_, year: number | null, rates: ExchangeRatesMode) => ({
						data: fixtures.sales.find(
							(data) => data.year === year && data.rates === rates,
						),
						issue: null,
					}),
				);
				ipcMain.handle(
					'reports:dividends',
					(_, year: number | null, basis: DividendBasis) => {
						const data = fixtures.calendars[basis];
						if (year === 2025) return { data: null, issue: 'server' };
						if (year === 2024 || year === 2027)
							return {
								issue: null,
								data: {
									...data,
									year,
									months: data.months.map(() => ({
										paid: 0,
										expected: 0,
										items: [],
									})),
									records:
										year === 2024
											? [
													{
														...data.records[0],
														exDate: '2024-12-01',
														paymentDate: '2024-12-15',
													},
												]
											: [],
									missingRate: year === 2024 ? 1 : 0,
									paid: 0,
									expected: 0,
									hasForecast: false,
									growthPercent: null,
									unknownDate: 0,
								},
							};
						return { data, issue: null };
					},
				);
				BrowserWindow.getAllWindows()[0]!.webContents.send(
					'session:changed',
					state,
				);
			},
			{
				dashboard: dashboardFixture(),
				system: systemOverviewFixture(),
				sales: [null, 2025, 2026].flatMap((year) => [
					salesFixture(year),
					salesFixture(year, 'historical'),
				]),
				calendars: {
					exDate: calendarFixture(),
					paymentDate: calendarFixture('paymentDate'),
				},
			},
		);
		await main.getByRole('link', { name: 'Uzavřené pozice' }).click();
		const rows = main.locator('details');
		await expect(rows).toHaveCount(3);
		await expect(rows.first()).toContainText('EXM');
		await screenshot('closed-positions');
		await main
			.getByRole('combobox', { name: 'Řazení prodejů' })
			.selectOption('loss');
		await expect(rows.first()).toContainText('NWI');
		await main.getByRole('searchbox').fill('ceska');
		await expect(rows).toHaveCount(1);
		await main.getByRole('searchbox').clear();
		await main
			.getByRole('combobox', { name: 'Účet brokera' })
			.selectOption('Broker A');
		await expect(rows).toHaveCount(1);
		await rows.locator('summary').click();
		await expect(main.getByText(/Doba držení 365 (dnů|dní)/)).toBeVisible();
		await main.getByRole('button', { name: /2026.*Kč/ }).click();
		await expect(rows).toHaveCount(2);
		await expect(main.getByText('Mimo výsledek prodejů')).toBeVisible();
		await expect(
			main.getByText('+20 240 Kč', { exact: true }).first(),
		).toBeVisible();
		await main.getByRole('button', { name: 'Historické kurzy' }).click();
		await expect(
			main.getByText('+27 390 Kč', { exact: true }).first(),
		).toBeVisible();
		await main
			.getByRole('combobox', { name: 'Rok prodeje' })
			.selectOption('2025');
		await expect(rows).toHaveCount(1);
		await expect(rows.first()).toContainText('ENE');
		await main.getByRole('button', { name: 'Všechny roky' }).click();
		await expect(rows).toHaveCount(3);
		await page.getByRole('link', { name: 'Přehled', exact: true }).click();
		await main.getByRole('link', { name: 'Dividendové centrum' }).click();
		await expect(
			main.getByRole('heading', { name: 'Říjen 2026' }),
		).toBeVisible();
		await screenshot('dividends');
		await expect(
			main.getByRole('button', { name: /Červen 2026/ }),
		).toContainText('Čvn');
		await expect(
			main.getByRole('button', { name: /Červenec 2026/ }),
		).toContainText('Čvc');
		await main.getByRole('button', { name: /Prosinec 2026/ }).click();
		await expect(main.getByText('Odhad', { exact: true })).toBeVisible();
		await main.getByRole('button', { name: 'Výhled', exact: true }).click();
		await expect(main.getByText('Oznámeno', { exact: true })).toBeVisible();
		await expect(main.getByRole('listitem')).toHaveCount(2);
		await screenshot('dividend-outlook');
		await main.getByRole('button', { name: 'Datum výplaty' }).click();
		await expect(main.getByRole('alert')).toContainText('Bez data výplaty (1)');
		await expect(main.getByRole('listitem')).toHaveCount(1);
		await main.getByRole('button', { name: 'Historie', exact: true }).click();
		const records = main.locator('tbody tr');
		await expect(records).toHaveCount(11);
		await main
			.getByRole('combobox', { name: 'Měsíc dividend' })
			.selectOption('unknown');
		await expect(records).toHaveCount(1);
		await expect(records.first()).toContainText('ENE');
		await main
			.getByRole('combobox', { name: 'Měsíc dividend' })
			.selectOption('');
		await main.getByRole('searchbox').fill('EXM');
		await expect(records).toHaveCount(4);
		await expect(main.getByText('Mimořádná')).toBeVisible();
		await screenshot('dividend-history');
		await main.getByRole('button', { name: 'Předchozí rok' }).click();
		await expect(main.getByRole('alert')).toContainText('Server nemohl');
		await expect(records).toHaveCount(0);
		await expect(main.getByText(/Zobrazená data pocházejí/)).toHaveCount(0);
		await main
			.getByRole('combobox', { name: 'Rok dividend' })
			.selectOption('2024');
		await expect(main.getByRole('alert')).toContainText('Chybějící kurzy (1)');
		await expect(records).toHaveCount(1);
		await main.getByRole('button', { name: 'Letos' }).click();
		await expect(records).toHaveCount(11);
		await main.getByRole('button', { name: 'Kalendář', exact: true }).click();
		await main.getByRole('button', { name: 'Další rok' }).click();
		await expect(
			main.getByText(/V tomto roce nemáte evidované ani očekávané/),
		).toBeVisible();
		await page.getByRole('link', { name: 'Nastavení', exact: true }).click();
		await main.getByRole('link', { name: 'Systémové informace' }).click();
		await expect(main.getByRole('heading', { level: 2 })).toHaveText([
			'Aktuálnost akcií',
			'Poslední aktualizace',
			'Další data',
			'Systém',
		]);
		await expect(main.locator('dt')).toHaveCount(17);
		await expect(main.getByText('32 z 32')).toBeVisible();
		await expect(main.getByText('22 z 24')).toBeVisible();
		await expect(main.getByText('— z 31')).toBeVisible();
		await expect(main.getByText('0 měn', { exact: true })).toBeVisible();
		await expect(main.getByText('4 ceny')).toBeVisible();
		await expect(main.getByText('22:28:14')).toBeVisible();
		await expect(main.getByText('06:06:00')).toBeVisible();
		await expect(main.locator('code')).toHaveText(['1.426', '1.414']);
		await screenshot('system-overview');
		await page.getByRole('link', { name: 'Nastavení', exact: true }).click();
		await page.getByRole('button', { name: 'Tmavý', exact: true }).click();
		await application.evaluate(({ BrowserWindow }) =>
			BrowserWindow.getAllWindows()[0]!.setSize(920, 640),
		);
		await expect.poll(() => page.evaluate(() => window.innerWidth)).toBe(920);
		await main.getByRole('link', { name: 'Systémové informace' }).click();
		await expect(main.getByText('22:45:03')).toBeVisible();
		await expect(main.getByText('Verze nasazení NGINX')).toBeInViewport();
		await screenshot('system-overview-small');
		await page.getByRole('link', { name: 'Uzavřené pozice' }).click();
		await expect(rows).toHaveCount(3);
		await rows.first().locator('summary').click();
		await main.evaluate((element) => {
			element.scrollTop = element.scrollHeight;
		});
		await screenshot('closed-small');
		await page.getByRole('link', { name: 'Dividendy', exact: true }).click();
		await expect(
			main.getByRole('heading', { name: 'Říjen 2026' }),
		).toBeVisible();
		await main.evaluate((element) => {
			element.scrollTop = element.scrollHeight;
		});
		await screenshot('dividends-small');
		await main.getByRole('button', { name: 'Historie', exact: true }).click();
		await expect(records).toHaveCount(11);
		await main
			.getByRole('heading', { name: 'Historie a oznámené nároky' })
			.evaluate((element) => element.scrollIntoView());
		expect(
			await page
				.locator('header')
				.evaluate((element) => element.getBoundingClientRect().top),
		).toBe(0);
		await screenshot('dividend-history-small');
		await application.evaluate(({ ipcMain }) => {
			ipcMain.removeHandler('reports:dividends');
			ipcMain.handle('reports:dividends', () => ({
				data: null,
				issue: 'network',
			}));
		});
		await main.getByRole('button', { name: 'Obnovit' }).click();
		await expect(main.getByText(/Zobrazená data pocházejí/)).toBeVisible();
		await expect(records).toHaveCount(11);
		await application.evaluate(({ BrowserWindow }) =>
			BrowserWindow.getAllWindows()[0]!.webContents.send('session:changed', {
				revision: 101,
				status: 'signed-in',
				user: { id: 'other', name: 'Other Investor', username: 'other' },
				issue: null,
				connection: { name: 'Test', serverUrl: 'https://example.test' },
			}),
		);
		await expect(records).toHaveCount(0);
		await expect(main.getByRole('alert')).toContainText('Server není dostupný');
		await expect(main.getByText(/Zobrazená data pocházejí/)).toHaveCount(0);
		expect(errors).toEqual([]);
	} finally {
		try {
			await application?.close();
		} finally {
			await rm(userData, { recursive: true, force: true });
		}
	}
});
