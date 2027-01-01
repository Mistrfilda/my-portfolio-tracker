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
	closedCryptoFixture,
	cryptoFixture,
	goalsFixture,
	portuFixture,
} from '../fixtures/assets';

test('crypto, Portu and goals', async () => {
	const userData = await mkdtemp(join(tmpdir(), 'portfolio-assets-test-'));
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
		const screenshot = async (name: string) => {
			expect(
				await main.evaluate((el) => el.scrollWidth <= el.clientWidth),
			).toBe(true);
			expect(
				await nav.evaluate((el) => el.scrollHeight <= el.clientHeight),
			).toBe(true);
			await page.screenshot({
				path: test.info().outputPath(name + '.png'),
				scale: 'css',
				animations: 'disabled',
			});
		};
		await open('Kryptoměny');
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
				const handlers: Record<string, unknown> = {
					'session:get': state,
					'dashboard:get': data.dashboard,
					'reports:crypto': { data: data.crypto, issue: null },
					'reports:portu': { data: data.portu, issue: null },
				};
				for (const [name, value] of Object.entries(handlers)) {
					ipcMain.removeHandler(name);
					ipcMain.handle(name, () => value);
				}
				ipcMain.removeHandler('reports:crypto-closed');
				ipcMain.handle('reports:crypto-closed', (_, rates: string) => ({
					data: rates === 'closing' ? data.closing : data.historical,
					issue: null,
				}));
				ipcMain.removeHandler('reports:goal-overview');
				ipcMain.handle('reports:goal-overview', (_, year: number | null) => ({
					data: year === 2025 ? data.previous : data.goals,
					issue: null,
				}));
				BrowserWindow.getAllWindows()[0]!.webContents.send(
					'session:changed',
					state,
				);
			},
			{
				dashboard: dashboardFixture(),
				crypto: cryptoFixture(),
				portu: portuFixture(),
				closing: closedCryptoFixture('closing'),
				historical: closedCryptoFixture('historical'),
				goals: goalsFixture(),
				previous: goalsFixture(2025),
			},
		);
		await main.getByRole('link', { name: 'Detail krypta' }).click();
		await expect(
			main.getByRole('img', { name: 'Vývoj ceny BTC v USD' }),
		).toBeVisible();
		await expect(main.locator('tbody tr')).toHaveCount(2);
		await screenshot('crypto');
		await main.getByRole('button', { name: /Ethereum/ }).click();
		await expect(
			main.getByRole('heading', { name: 'Nákupy · Ethereum' }),
		).toBeVisible();
		await expect(main.locator('tbody tr')).toHaveCount(1);
		await button('1M').click();
		await expect(button('1M')).toHaveAttribute('aria-pressed', 'true');
		await main.getByRole('searchbox').fill('sol');
		await expect(
			main.getByText('Pro zvolené období není dost cenových záznamů.'),
		).toBeVisible();
		await main.getByRole('searchbox').fill('missing');
		await expect(
			main.getByText('Žádná kryptoměna neodpovídá hledání.'),
		).toBeVisible();
		await button('Uzavřené').click();
		await expect(main.locator('tbody')).toContainText('5 000');
		await button('Historické kurzy').click();
		await expect(main.locator('tbody')).toContainText('7 000');
		await screenshot('crypto-closed');
		await open('Přehled');
		await main.getByRole('link', { name: 'Detail Portu' }).click();
		await expect(
			main.getByRole('img', { name: /Vývoj hodnoty a vkladů/ }),
		).toBeVisible();
		await screenshot('portu');
		await expect(main.locator('tbody tr')).toHaveCount(5);
		await button('Zobrazit vše').click();
		await expect(main.locator('tbody tr')).toHaveCount(25);
		await button('1M').click();
		await expect(main.locator('tbody tr')).toHaveCount(3);
		await main.getByRole('combobox').selectOption('reserve');
		await expect(main.getByText(/Jediný záznam/)).toContainText('400,00');
		await expect(main.locator('dd').first()).toContainText('500,00');
		await application.evaluate(({ ipcMain }) => {
			ipcMain.removeHandler('reports:portu');
			ipcMain.handle('reports:portu', () => ({ data: null, issue: 'network' }));
		});
		await button('Obnovit').click();
		await expect(main.getByRole('alert')).toContainText(
			'posledního úspěšného načtení',
		);
		await expect(main.locator('dd').first()).toContainText('500,00');
		await open('Přehled');
		await main.getByRole('link', { name: 'Historie cílů' }).click();
		await expect(
			main.getByRole('img', { name: 'Vývoj plnění · Investovaná částka' }),
		).toBeVisible();
		await expect(main.getByText(/Nejdelší série/)).toContainText('4 z 12');
		await expect(main.getByText(/Plán k dnešku/)).toBeVisible();
		await expect(
			main.getByRole('list', { name: 'Milníky plnění' }),
		).toBeVisible();
		await expect(
			main.getByRole('button', { name: /^Investovaná částka/ }),
		).toHaveAccessibleName(/Aktuálně 875\s000\sKč$/);
		await screenshot('goals');
		const performance = main.getByRole('button', { name: /Můj roční výnos/ });
		await expect(performance).toHaveAccessibleName(/Aktuálně -2\s%$/);
		await expect(performance).not.toContainText('-25 %');
		await performance.click();
		await expect(
			main.getByRole('img', { name: 'Vývoj plnění · Můj roční výnos' }),
		).toBeVisible();
		await expect(main.locator('dd').last()).toContainText('10 p. b.');
		await expect(main.getByText('8,4 p. b. za plánem')).toBeVisible();
		await main
			.getByRole('img', { name: 'Vývoj plnění · Můj roční výnos' })
			.scrollIntoViewIfNeeded();
		await screenshot('goals-twr');
		await button('Měsíční příjem z práce · Bře · Nesplněno').click();
		await expect(
			main.getByRole('button', { name: /^Měsíční příjem z práce Nesplněno/ }),
		).toHaveAccessibleName(/Výsledek 32\s000\sKč$/);
		await expect(main.getByText('Chybělo')).toBeVisible();
		await expect(main.locator('dd').last()).toContainText('18 000');
		await button('Zrušit filtr měsíce').click();
		await button('Plánované').click();
		await expect(
			main.getByRole('button', { name: /^Měsíční příjem z práce Plánováno/ }),
		).toHaveAccessibleName(/Cíl 50\s000\sKč$/);
		await expect(main.getByText(/Plnění se začne/)).toBeVisible();
		await main.getByRole('combobox').selectOption('2025');
		await expect(main.getByText(/Nejdelší série/)).toHaveCount(0);
		await expect(main.getByText('Nad cílem', { exact: true })).toBeVisible();
		await expect(main.locator('dd').last()).toContainText('50 000');
		await open('Nastavení');
		await button('Tmavý').click();
		await application.evaluate(({ BrowserWindow }) =>
			BrowserWindow.getAllWindows()[0]!.setSize(920, 640),
		);
		await expect.poll(() => page.evaluate(() => window.innerWidth)).toBe(920);
		await open('Cíle portfolia');
		await expect(main.getByRole('img', { name: /Vývoj plnění/ })).toBeVisible();
		await screenshot('goals-small');
		await open('Kryptoměny');
		await expect(
			main.getByRole('img', { name: /Vývoj ceny BTC/ }),
		).toBeVisible();
		await screenshot('crypto-small');
		await application.evaluate(({ ipcMain, BrowserWindow }) => {
			ipcMain.removeHandler('reports:crypto');
			ipcMain.handle('reports:crypto', () => ({
				data: { generatedAt: '2026-10-25T10:00:00Z', items: [] },
				issue: null,
			}));
			BrowserWindow.getAllWindows()[0]!.webContents.send('session:changed', {
				revision: 101,
				status: 'signed-in',
				user: { id: 'second', name: 'Other Investor', username: 'other' },
				issue: null,
				connection: { name: 'Test', serverUrl: 'https://example.test' },
			});
		});
		await expect(
			main.getByText(/Zatím nemáte žádné otevřené kryptopozice/),
		).toBeVisible();
		await expect(main.getByText('Bitcoin')).toHaveCount(0);
		await open('Portu');
		await expect(main.getByRole('alert')).toContainText('Server není dostupný');
		await expect(main.getByText('Investiční rezerva')).toHaveCount(0);
		expect(errors).toEqual([]);
	} finally {
		try {
			await application?.close();
		} finally {
			await rm(userData, { recursive: true, force: true });
		}
	}
});
