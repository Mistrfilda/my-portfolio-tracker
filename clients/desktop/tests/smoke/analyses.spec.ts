import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import {
	_electron as electron,
	expect,
	test,
	type ElectronApplication,
} from '@playwright/test';
import {
	analysesFixture,
	analysisFixture,
	marketFixture,
} from '../fixtures/analyses';

test('AI analysis history, summaries and saved company recommendations', async () => {
	const userData = await mkdtemp(join(tmpdir(), 'portfolio-analyses-test-'));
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
		const capture = async (name: string) => {
			expect(
				await main.evaluate(
					(element) => element.scrollWidth <= element.clientWidth,
				),
			).toBe(true);
			expect(
				await nav
					.locator(':scope > div')
					.first()
					.evaluate((element) => element.scrollHeight <= element.clientHeight),
			).toBe(true);
			await page.screenshot({
				path: test.info().outputPath(name + '.png'),
				scale: 'css',
				animations: 'disabled',
			});
		};
		await open('AI analýzy');
		await expect(button('Přihlásit se')).toBeVisible();
		const data = {
			page: analysesFixture(),
			detail: analysisFixture(),
			market: marketFixture(),
		};
		await application.evaluate(({ ipcMain, BrowserWindow }, data) => {
			const state = {
				revision: 100,
				status: 'signed-in',
				user: { id: 'fixture', name: 'Test Investor', username: 'test' },
				issue: null,
				connection: { name: 'Test', serverUrl: 'https://example.test' },
			};
			for (const name of [
				'session:get',
				'reports:ai-analyses',
				'reports:ai-analysis',
			])
				ipcMain.removeHandler(name);
			ipcMain.handle('session:get', () => state);
			ipcMain.handle('reports:ai-analyses', (_, page: number, type: string) => {
				if (page === 1 && type === 'all')
					return { data: data.page, issue: null };
				const items =
					type === 'market'
						? [data.market.run]
						: page === 2
							? [data.page.items[0]!]
							: [];
				return {
					data: { ...data.page, page, hasMore: false, items },
					issue: null,
				};
			});
			ipcMain.handle('reports:ai-analysis', (_, id: string) => {
				const result = [data.detail, data.market].find(
					(item) => item.run.id === id,
				);
				return result
					? { data: result, issue: null }
					: { data: null, issue: 'server' };
			});
			BrowserWindow.getAllWindows()[0]!.webContents.send(
				'session:changed',
				state,
			);
		}, data);
		const first = main.getByRole('button', { name: /EXM Example Technology/ });
		const second = main.getByRole('button', { name: /NTH North Bank/ });
		const market = main.getByText('Trhy reagovaly na změnu sazeb.');
		await expect(first).toContainText('Držet');
		const companies = main.locator('button[aria-expanded]');
		await expect(companies).toHaveText([
			/^NTH/,
			/^SRE/,
			/^EXM/,
			/^ULS/,
			/^WST/,
			/^ALT/,
		]);
		await expect(second.getByTitle('Podhodnocená')).toHaveClass(
			/text-positive/,
		);
		await expect(companies.last().getByTitle('Nadhodnocená')).toHaveClass(
			/text-negative/,
		);
		const yieldValue = second.getByText('5,2 %', { exact: true });
		await expect(yieldValue).toHaveClass(/bg-positive/);
		await expect(first).toContainText('Vysoká jistota');
		await expect(first).toContainText('Rezerva');
		await expect(first.getByText('0 %', { exact: true })).toBeVisible();
		await expect(
			main.getByRole('button', { name: /Čeká na zpracování/ }),
		).toBeDisabled();
		await expect(main.getByText('Souhrn doporučení')).toBeVisible();
		await main.getByLabel('Skupina firem').selectOption('portfolio');
		await expect(main.getByLabel('Skupina firem')).toHaveValue('portfolio');
		await main.getByLabel('Skupina firem').selectOption('');
		await capture('analyses');
		await main.getByText(/Další části analýzy/).click();
		await expect(main.getByText('Rizika koncentrace')).toBeVisible();
		await main.getByText(/Další části analýzy/).click();
		await first.click();
		await expect(main.getByText('Zdůvodnění')).toBeVisible();
		await expect(
			main.locator('dl > div').filter({ hasText: 'Rozpětí odhadu' }),
		).toContainText('110,00');
		await expect(main.getByText('Stabilní', { exact: true })).toBeVisible();
		await expect(main.locator('section strong')).toHaveText([
			'42 %',
			'125 USD',
			'3,25 %',
			'+12 %',
			'5 %',
		]);
		await first.evaluate((element) =>
			element.scrollIntoView({ block: 'start' }),
		);
		await capture('analysis-detail');
		await main.getByLabel('Název nebo ticker').fill('udolni');
		await expect(first).toHaveCount(0);
		await expect(main.getByText('ULS')).toBeVisible();
		await main.getByLabel('Doporučení AI').selectOption('add_more');
		await button('Zrušit filtry').click();
		await main.getByLabel('Doporučení AI').selectOption('add_more');
		await expect(first).toHaveCount(0);
		await expect(second).toBeVisible();
		await expect(yieldValue).toHaveClass(/bg-positive/);
		await main.getByRole('button', { name: /^Trhy 18/ }).click();
		await expect(market).toBeVisible();
		await expect(second).toHaveCount(0);
		await main.getByRole('button', { name: /^Akcie: EXM/ }).click();
		await expect(main.getByRole('alert')).toBeVisible();
		await expect(market).toHaveCount(0);
		await button('Další stránka').click();
		await expect(main.getByText('Strana 2')).toBeVisible();
		await expect(main.getByText(/na této stránce čekají/)).toBeVisible();
		await button('Trhy').click();
		await expect(market).toBeVisible();
		await expect(main.getByText('Strana 2')).toHaveCount(0);
		await button('Jedna akcie').click();
		await expect(main.getByText(/Pro vybraný typ/)).toBeVisible();
		await open('Nastavení');
		await button('Tmavý').click();
		await application.evaluate(({ BrowserWindow }) =>
			BrowserWindow.getAllWindows()[0]!.setSize(920, 640),
		);
		await expect.poll(() => page.evaluate(() => window.innerWidth)).toBe(920);
		await open('AI analýzy');
		await expect(first).toBeVisible();
		await expect(first.getByText('3,25 %', { exact: true })).toBeVisible();
		await capture('analyses-small');
		await first.click();
		await first.evaluate((element) =>
			element.scrollIntoView({ block: 'start' }),
		);
		await capture('analysis-company');
		await application.evaluate(
			({ ipcMain, BrowserWindow }, empty) => {
				ipcMain.removeHandler('reports:ai-analyses');
				ipcMain.handle('reports:ai-analyses', () => ({
					data: empty,
					issue: null,
				}));
				BrowserWindow.getAllWindows()[0]!.webContents.send('session:changed', {
					revision: 101,
					status: 'signed-in',
					user: { id: 'other', name: 'Other Investor', username: 'other' },
					issue: null,
					connection: { name: 'Test', serverUrl: 'https://example.test' },
				});
			},
			{ ...data.page, items: [], hasMore: false },
		);
		await expect(
			main.getByText(/Zatím nemáte žádné uložené AI analýzy/),
		).toBeVisible();
		await expect(first).toHaveCount(0);
		await expect(main.getByText('Zdůvodnění')).toHaveCount(0);
		expect(errors).toEqual([]);
	} finally {
		try {
			await application?.close();
		} finally {
			await rm(userData, { recursive: true, force: true });
		}
	}
});
