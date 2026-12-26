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
	periodFixture,
	reportsFixture,
	statisticsFixture,
} from '../fixtures/statistics';

test('performance comparisons and saved reports', async () => {
	const userData = await mkdtemp(join(tmpdir(), 'portfolio-statistics-test-'));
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
		const nav = page.getByRole('navigation');
		const open = (name: string) =>
			nav.getByRole('link', { name, exact: true }).click();
		const button = (name: string) =>
			main.getByRole('button', { name, exact: true });
		const select = main.getByRole('combobox', { name: 'Období', exact: true });
		const reference = main.getByRole('combobox', {
			name: 'Porovnat s',
			exact: true,
		});
		const capture = async (name: string) => {
			expect(
				await main.evaluate((el) => el.clientWidth >= el.scrollWidth),
			).toBe(true);
			expect(
				await nav.evaluate((el) => el.clientHeight >= el.scrollHeight),
			).toBe(true);
			await page.screenshot({
				path: test.info().outputPath(name + '.png'),
				scale: 'css',
				animations: 'disabled',
			});
		};
		await open('Statistiky');
		await expect(button('Přihlásit se')).toBeVisible();
		await open('Přehled');
		await application.evaluate(
			({ ipcMain, BrowserWindow }, data) => {
				const state = {
					revision: 100,
					status: 'signed-in',
					user: { id: 'fixture', name: 'Test Investor', username: 'test' },
					issue: null,
					connection: { name: 'Test', serverUrl: 'https://example.test' },
				};
				for (const name of [
					'session:get',
					'dashboard:get',
					'reports:statistics',
					'reports:period-reports',
					'reports:period-report',
				])
					ipcMain.removeHandler(name);
				ipcMain.handle('session:get', () => state);
				ipcMain.handle('dashboard:get', () => data.dashboard);
				ipcMain.handle('reports:statistics', () => ({
					data: data.statistics,
					issue: null,
				}));
				ipcMain.handle('reports:period-reports', (_, page: number) => ({
					data: page === 1 ? data.first : data.second,
					issue: null,
				}));
				ipcMain.handle('reports:period-report', (_, id: string) =>
					id === data.detail.report.id
						? { data: data.detail, issue: null }
						: { data: null, issue: 'data-unavailable' },
				);
				BrowserWindow.getAllWindows()[0]!.webContents.send(
					'session:changed',
					state,
				);
			},
			{
				dashboard: dashboardFixture(),
				statistics: statisticsFixture(),
				first: reportsFixture(),
				second: reportsFixture(2),
				detail: periodFixture(),
			},
		);

		await main
			.getByRole('link', { name: 'Podrobné statistiky · Říj 2026' })
			.click();
		await expect(select).toHaveValue('2026-10');
		await expect(reference).toHaveValue('2025-10');
		await button('Celý rok 2026').click();
		await expect(reference).toHaveValue('2025-year');
		await expect(main.getByText('+1,08 p. b.', { exact: true })).toBeVisible();
		await capture('statistics');
		await button('Prohodit období').click();
		await expect(select).toHaveValue('2025-year');
		await expect(reference).toHaveValue('2026-year');
		await expect(main.getByText('-1,08 p. b.', { exact: true })).toBeVisible();
		await button('Výnos (TWR)').click();
		await main.getByRole('button', { name: /^Bře 2025/ }).click();
		await expect(select).toHaveValue('2025-3');
		await expect(reference).toHaveValue('2026-3');
		await reference.selectOption('2026-8');
		await main.getByRole('button', { name: /^Dub 2025/ }).click();
		await expect(reference).toHaveValue('2026-8');
		await reference.selectOption('');
		await expect(
			main.getByRole('heading', { name: 'Rozklad výsledku' }),
		).toBeVisible();
		await button('Uložené přehledy').click();
		await expect(main.getByText('Výpočet selhal')).toBeVisible();
		await expect(
			main.getByRole('button', { name: /Otevřít přehled/ }),
		).toHaveCount(7);
		await capture('archive');
		await button('Další stránka').click();
		await expect(main.getByText('Strana 2')).toBeVisible();
		await expect(
			main.getByRole('button', { name: /Otevřít přehled/ }),
		).toHaveCount(0);
		await button('Předchozí stránka').click();
		const reports = main.getByRole('button', { name: /Otevřít přehled/ });
		await reports.first().click();
		await expect(
			main.getByRole('img', { name: /Vývoj hodnoty a investované částky/ }),
		).toBeVisible();
		await expect(
			main.getByText(/Přehled obsahuje neúplné údaje/),
		).toBeVisible();
		await capture('period');
		await button('Příspěvky aktiv').click();
		const assets = main.locator('summary');
		await expect(assets.first()).toContainText('Example Technology');
		await button('Nejnižší příspěvek').click();
		await expect(assets.first()).toContainText('Bitcoin');
		await assets.first().click();
		await expect(
			main.locator('details[open]').getByText('Nákupy'),
		).toBeVisible();
		await capture('contributions');
		await main.getByLabel('Typ aktiva').selectOption('portu');
		await expect(assets).toHaveCount(1);
		await main.getByRole('searchbox').fill('dlouhodobe');
		await expect(assets.first()).toContainText('Dlouhodobé portfolio');
		await button('Dividendy').click();
		await expect(main.locator('tbody tr')).toHaveCount(2);
		await expect(
			main.locator('tbody tr').last().locator('td').last(),
		).toHaveText('—');
		await capture('period-dividends');
		await main.getByRole('searchbox').fill('exm');
		await expect(main.locator('tbody tr')).toHaveCount(1);
		await button('Zpět na seznam').click();
		await reports.nth(1).click();
		await expect(main.getByRole('alert')).toContainText('chybí data');
		await expect(main.getByText(/Example Technology/)).toHaveCount(0);

		await open('Nastavení');
		await button('Tmavý').click();
		await application.evaluate(({ BrowserWindow }) =>
			BrowserWindow.getAllWindows()[0]!.setSize(920, 640),
		);
		await expect.poll(() => page.evaluate(() => window.innerWidth)).toBe(920);
		await open('Statistiky');
		await expect(select).toHaveValue('2026-year');
		await capture('statistics-small');
		await application.evaluate(({ ipcMain }) => {
			ipcMain.removeHandler('reports:statistics');
			ipcMain.handle('reports:statistics', () => ({
				data: null,
				issue: 'network',
			}));
		});
		await button('Obnovit').click();
		await expect(main.getByRole('alert')).toContainText(
			'posledního úspěšného načtení',
		);
		await expect(select).toHaveValue('2026-year');
		await button('Uložené přehledy').click();
		await reports.first().click();
		await button('Příspěvky aktiv').click();
		await expect(assets).toHaveCount(4);
		await capture('contributions-small');
		await application.evaluate(({ BrowserWindow }) =>
			BrowserWindow.getAllWindows()[0]!.webContents.send('session:changed', {
				revision: 101,
				status: 'signed-in',
				user: { id: 'other', name: 'Other Investor', username: 'other' },
				issue: null,
				connection: { name: 'Test', serverUrl: 'https://example.test' },
			}),
		);
		await expect(main.getByRole('alert')).toContainText('Server není dostupný');
		await expect(main.getByText(/Example Technology/)).toHaveCount(0);
		await expect(select).toHaveCount(0);
		expect(errors).toEqual([]);
	} finally {
		try {
			await application?.close();
		} finally {
			await rm(userData, { recursive: true, force: true });
		}
	}
});
