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
import { stocksFixture } from '../fixtures/stocks';
import { salesFixture } from '../fixtures/reports';
import type { WatchlistInput } from '../../src/shared/portfolio';
import {
	researchFixture,
	watchlistFixture,
	valuationsFixture,
} from '../fixtures/research';

test('compares watchlist targets, valuations and saved analyses in an isolated profile', async () => {
	const userData = await mkdtemp(join(tmpdir(), 'portfolio-research-test-'));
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
		const dialog = page.getByRole('dialog');
		const screenshot = async (name: string) => {
			expect(
				await page
					.locator('main,[role=dialog]')
					.evaluateAll((elements) =>
						elements.every((item) => item.scrollWidth <= item.clientWidth),
					),
			).toBe(true);
			await page.screenshot({
				path: test.info().outputPath(name + '.png'),
				scale: 'css',
				animations: 'disabled',
			});
		};
		await page.getByRole('link', { name: 'Watchlist' }).click();
		await expect(
			main.getByRole('button', { name: 'Přihlásit se', exact: true }),
		).toBeVisible();
		const research = researchFixture();
		const stocks = stocksFixture();
		stocks.items[0]!.stock.id = research.valuation.quote.stock.id;
		const closed = salesFixture();
		closed.items[0]!.stock.id = research.valuation.quote.stock.id;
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
					'stocks:get': { data: data.stocks, issue: null },
					'reports:closed': { data: data.closed, issue: null },
					'reports:watchlist': { data: data.watchlist, issue: null },
					'reports:valuations': { data: data.valuations, issue: null },
				};
				for (const [name, value] of Object.entries(handlers)) {
					ipcMain.removeHandler(name);
					ipcMain.handle(name, () => value);
				}
				ipcMain.removeHandler('portfolio:watchlist-save');
				ipcMain.handle(
					'portfolio:watchlist-save',
					(_, input: WatchlistInput) => {
						const entries = data.watchlist.items;
						if (
							entries.some(
								(entry) =>
									entry.ticker === input.ticker && entry.id !== input.id,
							)
						)
							return { issue: 'duplicate', positionId: null };
						const id = input.id ?? 'new-entry';
						const saved = { ...input, id, quotes: [] };
						if (input.id)
							entries[entries.findIndex((entry) => entry.id === id)] = saved;
						else entries.push(saved);
						return { id, queued: null, issue: null };
					},
				);
				ipcMain.removeHandler('portfolio:watchlist-remove');
				ipcMain.handle('portfolio:watchlist-remove', (_, id: string) => {
					data.watchlist.items = data.watchlist.items.filter(
						(entry) => entry.id !== id,
					);
					return { id, queued: null, issue: null };
				});
				ipcMain.removeHandler('reports:research');
				ipcMain.handle('reports:research', (_, id: string) =>
					id === data.research.valuation.quote.stock.id
						? { data: data.research, issue: null }
						: { data: null, issue: 'server' },
				);
				BrowserWindow.getAllWindows()[0]!.webContents.send(
					'session:changed',
					state,
				);
			},
			{
				dashboard: dashboardFixture(),
				stocks,
				closed,
				research,
				watchlist: watchlistFixture(),
				valuations: valuationsFixture(),
			},
		);
		const input = main.getByLabel('Aktuální kurz');
		await expect(input).toHaveValue('125');
		await screenshot('watchlist');
		await input.fill('80,00');
		await expect(main.getByText('+25 %', { exact: true })).toBeVisible();
		await main.getByLabel('Titul s cílovou cenou').selectOption({ index: 2 });
		await expect(input).toHaveValue('');
		await main.getByRole('button', { name: /Použít NYSE/ }).click();
		await expect(input).toHaveValue('205');
		await main.getByRole('button', { name: 'Porovnat ručně' }).click();
		await expect(input).toHaveValue('');
		await input.fill('0');
		await expect(main.getByText('Zadejte kladnou cenu.')).toBeVisible();
		await main
			.getByRole('button', { name: /Detail akcie Example Technology/ })
			.click();
		await expect(
			dialog.getByRole('heading', { name: 'Vývoj ceny' }),
		).toBeVisible();
		await page.keyboard.press('Escape');
		await main.getByRole('button', { name: 'Přidat titul' }).click();
		await dialog.getByLabel('Název společnosti').fill('Orbit');
		await dialog.getByLabel('Ticker').fill('EXM');
		await dialog.getByLabel('Cílová nákupní cena').fill('12,25');
		const add = dialog.getByRole('button', { name: 'Přidat titul' });
		await expect(add).toBeDisabled();
		await dialog.getByLabel('Měna').selectOption('EUR');
		await add.click();
		await expect(dialog.getByRole('alert')).toContainText('Tento ticker');
		await dialog.getByLabel('Ticker').fill('ORB');
		await expect(dialog.getByRole('alert')).toHaveCount(0);
		await screenshot('watchlist-add');
		await add.click();
		await expect(main.getByText('Vstupní cena · ORB')).toBeVisible();
		await main.getByRole('button', { name: 'Upravit ORB' }).click();
		await expect(dialog.getByLabel('Cílová nákupní cena')).toHaveValue('12.25');
		await dialog.getByLabel('Cílová nákupní cena').fill('');
		await dialog.getByRole('button', { name: 'Uložit změny' }).click();
		await expect(main.getByText('ORB · Bez cílové ceny')).toBeVisible();
		await main.getByRole('button', { name: 'Odebrat ORB' }).click();
		await dialog.getByRole('button', { name: 'Zrušit' }).click();
		await main.getByRole('button', { name: 'Odebrat ORB' }).click();
		await dialog.getByRole('button', { name: 'Odebrat titul' }).click();
		await expect(main.getByText('Orbit', { exact: true })).toHaveCount(0);
		await main.getByRole('button', { name: /Sdílený seznam/ }).click();
		await main
			.getByRole('button', { name: 'Přidat SOL do mého seznamu' })
			.click();
		await expect(dialog.getByLabel('Název společnosti')).toHaveValue(
			'Solaris Group',
		);
		await expect(dialog.getByLabel('Měna')).toHaveValue('EUR');
		await page.keyboard.press('Escape');
		await main.getByRole('searchbox').fill('ceska');
		await main.getByRole('button', { name: /Česká energie/ }).click();
		await expect(dialog.getByRole('alert')).toContainText('Server nemohl');
		await page.keyboard.press('Escape');
		await expect(main.getByRole('searchbox')).toHaveValue('ceska');
		await page.getByRole('link', { name: 'Valuace' }).click();
		const rows = main.locator('button[aria-haspopup=dialog]');
		await expect(rows).toHaveCount(5);
		await expect(rows.first()).toContainText('EXM');
		await screenshot('valuations');
		await main.getByLabel('Řazení valuací').selectOption('safety');
		await expect(rows.first()).toContainText('82 / 100');
		await main.getByLabel('Řazení valuací').selectOption('lowest');
		await expect(rows.first()).toContainText('NWI');
		await main.getByRole('button', { name: 'S odhadem AI' }).click();
		await expect(rows).toHaveCount(1);
		await rows.first().click();
		await expect(dialog.getByText('Chybí očekávaná dividenda.')).toBeVisible();
		await screenshot('models');
		await dialog.getByRole('button', { name: 'Přehled' }).click();
		await expect(
			dialog.getByRole('img', { name: 'Vývoj ceny akcie v USD' }),
		).toBeVisible();
		await screenshot('research');
		await expect(
			dialog.getByRole('heading', { name: 'Výsledek včetně dividend' }),
		).toBeVisible();
		await dialog.getByRole('button', { name: '1D', exact: true }).click();
		await expect(
			dialog.getByRole('button', { name: '1D', exact: true }),
		).toHaveAttribute('aria-pressed', 'true');
		await dialog.getByRole('button', { name: '1M' }).click();
		await expect(dialog.getByRole('button', { name: '1M' })).toHaveAttribute(
			'aria-pressed',
			'true',
		);
		await dialog.getByRole('button', { name: 'AI analýzy' }).click();
		await expect(dialog.getByText('Pozorně sledovat')).toBeVisible();
		await expect(dialog.getByText('Rostoucí', { exact: true })).toBeVisible();
		await expect(dialog.getByText('3,25 %', { exact: true })).toBeVisible();
		await expect(
			dialog.locator('dl > div').filter({ hasText: 'Ocenění AI' }),
		).toContainText('Podhodnocená');
		await screenshot('analysis');
		await dialog.getByLabel('Datum AI analýzy').selectOption('1');
		await expect(dialog.getByText('Rostoucí', { exact: true })).toHaveCount(0);
		await expect(dialog.getByText('Starší rozbor <b>EXM</b>')).toBeVisible();
		await dialog.getByRole('button', { name: 'Zavřít detail akcie' }).click();
		await expect(rows).toHaveCount(1);
		await page.getByRole('link', { name: 'Akcie a pozice' }).click();
		await main.getByRole('button', { name: 'Detail akcie' }).click();
		await expect(dialog.getByText('V portfoliu · 10 ks')).toBeVisible();
		await page.keyboard.press('Escape');
		await page.getByRole('link', { name: 'Uzavřené pozice' }).click();
		await main.locator('summary').first().click();
		await main.getByRole('button', { name: 'Detail akcie' }).first().click();
		await expect(dialog.getByText('V portfoliu · 10 ks')).toBeVisible();
		await page.keyboard.press('Escape');
		await page.getByRole('link', { name: 'Nastavení' }).click();
		await page.getByRole('button', { name: 'Tmavý', exact: true }).click();
		await application.evaluate(({ BrowserWindow }) =>
			BrowserWindow.getAllWindows()[0]!.setSize(920, 640),
		);
		await expect.poll(() => page.evaluate(() => window.innerWidth)).toBe(920);
		await page.getByRole('link', { name: 'Watchlist' }).click();
		await expect(input).toHaveValue('125');
		await screenshot('watchlist-small');
		await page.getByRole('link', { name: 'Valuace' }).click();
		await expect(rows).toHaveCount(5);
		await screenshot('valuations-small');
		await rows.first().click();
		await dialog.getByRole('button', { name: 'AI analýzy' }).click();
		await expect(dialog.getByText('Pozorně sledovat')).toBeVisible();
		await screenshot('analysis-small');
		await application.evaluate(({ BrowserWindow, ipcMain }) => {
			ipcMain.removeHandler('reports:valuations');
			ipcMain.handle('reports:valuations', () => ({
				data: null,
				issue: 'network',
			}));
			BrowserWindow.getAllWindows()[0]!.webContents.send('session:changed', {
				revision: 101,
				status: 'signed-in',
				user: { id: 'other', name: 'Other Investor', username: 'other' },
				issue: null,
				connection: { name: 'Test', serverUrl: 'https://example.test' },
			});
		});
		await expect(dialog).toHaveCount(0);
		await expect(rows).toHaveCount(0);
		await expect(main.getByRole('alert')).toContainText('Server není dostupný');
		expect(errors).toEqual([]);
	} finally {
		try {
			await application?.close();
		} finally {
			await rm(userData, { recursive: true, force: true });
		}
	}
});
