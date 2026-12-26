import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import {
	_electron as electron,
	expect,
	test,
	type ElectronApplication,
} from '@playwright/test';
import { cashPlanFixture, planFixture, plansFixture } from '../fixtures/plans';
import { researchFixture } from '../fixtures/research';

test('saved AI investment plans, stock research and cash reserve', async () => {
	const userData = await mkdtemp(join(tmpdir(), 'portfolio-plans-test-'));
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
		const plans = main.getByRole('button', { name: /Otevřít plán/ });
		const capture = async (name: string) => {
			expect(
				await main.evaluate((el) => el.clientWidth >= el.scrollWidth),
			).toBe(true);
			expect(
				await nav.evaluate(
					(el) =>
						el.clientHeight >= el.scrollHeight &&
						el.clientWidth >= el.scrollWidth,
				),
			).toBe(true);
			await page.screenshot({
				path: test.info().outputPath(name + '.png'),
				scale: 'css',
				animations: 'disabled',
			});
		};
		await open('AI investiční plány');
		await expect(button('Přihlásit se')).toBeVisible();
		const cash = cashPlanFixture();
		cash.decision.summary +=
			' ' +
			'Delší komentář k vývoji cen. '.repeat(20) +
			'<strong>Text</strong>';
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
					'reports:investment-plans',
					'reports:investment-plan',
					'reports:research',
				])
					ipcMain.removeHandler(name);
				ipcMain.handle('session:get', () => state);
				ipcMain.handle('reports:investment-plans', (_, page: number) => ({
					data: page === 1 ? data.first : data.second,
					issue: null,
				}));
				ipcMain.handle('reports:investment-plan', (_, id: string) => {
					const plan = data.details.find((entry) => entry.plan.id === id);
					return plan
						? { data: plan, issue: null }
						: { data: null, issue: 'data-unavailable' };
				});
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
				first: plansFixture(),
				second: plansFixture(2),
				details: [planFixture(), cash],
				research: researchFixture(),
			},
		);
		await expect(main.getByText('Čeká na zpracování')).toBeVisible();
		await expect(plans).toHaveCount(9);
		await capture('plans');
		await button('Další stránka').click();
		await expect(plans).toHaveCount(1);
		await plans.first().click();
		await expect(main.getByRole('alert')).toContainText('chybí data');
		await button('Zpět na seznam').click();
		await expect(main.getByText('Strana 2')).toBeVisible();
		await button('Předchozí stránka').click();
		await expect(plans).toHaveCount(9);
		await plans.first().click();
		await expect(
			main.getByRole('heading', { name: 'Investovat část rozpočtu' }),
		).toBeVisible();
		await expect(
			main.getByLabel('Rozdělení rozpočtu').getByRole('listitem'),
		).toHaveCount(3);
		await expect(main.getByText('Podíl po plném vkladu')).toBeVisible();
		await expect(main.getByText('4,76 %', { exact: true })).toBeVisible();
		await expect(main.getByText(/Výchozí analýza/)).toBeVisible();
		await expect(
			main.getByRole('heading', { name: 'Zvažované alternativy' }),
		).toBeVisible();
		await capture('investment-plan');
		const stocks = main.locator('summary');
		await expect(stocks).toHaveCount(2);
		await stocks.first().click();
		await expect(
			main.getByText('Investiční teze', { exact: true }).first(),
		).toBeVisible();
		await stocks
			.first()
			.evaluate((el) => el.scrollIntoView({ block: 'start' }));
		await capture('plan-stock');
		await button('Aktuální detail akcie').click();
		const dialog = page.getByRole('dialog');
		await expect(dialog.getByText(/US0000000001/)).toBeVisible();
		await dialog.getByRole('button', { name: 'Zavřít detail akcie' }).click();
		await stocks.first().click();
		await stocks.last().click();
		await expect(button('Aktuální detail akcie')).toHaveCount(0);
		await expect(
			main.getByText('Chybí poslední závěrečná cena.'),
		).toBeVisible();
		await expect(main.locator('details[open] dd').first()).toHaveText('—');
		await button('Zpět na seznam').click();
		await plans.nth(1).click();
		await expect(
			main.getByRole('heading', { name: 'Ponechat v hotovosti' }),
		).toBeVisible();
		await expect(stocks).toHaveCount(0);
		await expect(main.getByText('Doporučené nákupy')).toHaveCount(0);
		await expect(main.getByLabel('Rozdělení rozpočtu')).toContainText('100 %');
		await button('Celé zdůvodnění').click();
		await expect(main.getByText('<strong>Text</strong>')).toBeVisible();
		await button('Zkrátit zdůvodnění').click();
		await expect(button('Celé zdůvodnění')).toHaveAttribute(
			'aria-expanded',
			'false',
		);

		await open('Nastavení');
		await button('Tmavý').click();
		await application.evaluate(({ BrowserWindow }) =>
			BrowserWindow.getAllWindows()[0]!.setSize(920, 640),
		);
		await expect.poll(() => page.evaluate(() => window.innerWidth)).toBe(920);
		await open('AI investiční plány');
		await expect(plans).toHaveCount(9);
		await capture('plans-small');
		await plans.first().click();
		await expect(stocks).toHaveCount(2);
		await capture('plan-small');
		await stocks.last().click();
		await stocks.last().evaluate((el) => el.scrollIntoView({ block: 'start' }));
		await capture('plan-company-small');
		await application.evaluate(({ ipcMain }) => {
			ipcMain.removeHandler('reports:investment-plan');
			ipcMain.handle('reports:investment-plan', () => ({
				data: null,
				issue: 'network',
			}));
		});
		await button('Obnovit').click();
		await expect(main.getByRole('alert')).toContainText(
			'posledního úspěšného načtení',
		);
		await expect(stocks).toHaveCount(2);
		await application.evaluate(
			({ ipcMain, BrowserWindow }, empty) => {
				ipcMain.removeHandler('reports:investment-plans');
				ipcMain.handle('reports:investment-plans', () => ({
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
			{ ...plansFixture(), items: [], hasMore: false },
		);
		await expect(
			main.getByText('Zatím nemáte žádné uložené investiční plány.'),
		).toBeVisible();
		await expect(main.getByText(/Example Technology/)).toHaveCount(0);
		await expect(plans).toHaveCount(0);
		expect(errors).toEqual([]);
	} finally {
		try {
			await application?.close();
		} finally {
			await rm(userData, { recursive: true, force: true });
		}
	}
});
