import { defaults, projection } from '../fixtures/independence';
import { goalsFixture } from '../fixtures/assets';
import type { GoalInput } from '../../src/shared/portfolio';
import type { IndependenceInput } from '../../src/shared/independence';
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
	expenseFixture,
	incomeFixture,
	workFixture,
	workPageFixture,
	taxFixture,
} from '../fixtures/finance';

test('reads personal finances, filters expenses and opens saved work and tax reports', async () => {
	const userData = await mkdtemp(join(tmpdir(), 'portfolio-desktop-finance-'));
	const executablePath = process.env.DESKTOP_EXECUTABLE;
	let app: ElectronApplication | undefined;
	try {
		app = await electron.launch({
			...(executablePath ? { executablePath } : {}),
			args: [
				...(executablePath ? [] : [resolve('.')]),
				'--user-data-dir=' + userData,
			],
		});
		const page = await app.firstWindow();
		const errors: string[] = [];
		page.on('pageerror', (error) => errors.push(error.message));
		const main = page.getByRole('main');
		const nav = page.getByRole('navigation');
		const open = (name: string) =>
			nav.getByRole('link', { name, exact: true }).click();
		const capture = async (name: string) => {
			expect(
				await main.evaluate((el) => el.scrollWidth <= el.clientWidth),
			).toBe(true);
			expect(
				await nav
					.locator(':scope > div')
					.first()
					.evaluate((el) => el.scrollHeight <= el.clientHeight),
			).toBe(true);
			await page.screenshot({
				path: test.info().outputPath(name + '.png'),
				scale: 'css',
				animations: 'disabled',
			});
		};
		await open('Přehled výdajů');
		await expect(
			main.getByRole('button', { name: 'Přihlásit se' }),
		).toBeVisible();
		await expect(
			page.evaluate(() => window.desktop!.reports.expenses(2026, 0)),
		).rejects.toThrow();
		await expect(
			page.evaluate(() => window.desktop!.reports.workReport('../other')),
		).rejects.toThrow();
		expect(
			await page.evaluate(() => window.desktop!.reports.taxes(2026)),
		).toEqual({ data: null, issue: 'session' });
		const fixtures = {
			defaults,
			projection,
			goals: goalsFixture(),
			expenses: expenseFixture(),
			income: incomeFixture(),
			list: workPageFixture(),
			detail: workFixture(),
			taxes: taxFixture(),
			year: new Date().getFullYear(),
		};
		await app.evaluate(({ ipcMain, BrowserWindow }, data) => {
			const state = {
				revision: 100,
				status: 'signed-in',
				user: { id: 'fixture', name: 'Test Investor', username: 'test' },
				issue: null,
				connection: { name: 'Test', serverUrl: 'https://example.test' },
			};
			for (const name of [
				'session:get',
				'reports:expenses',
				'reports:work-income',
				'reports:work-reports',
				'reports:work-report',
				'reports:taxes',
				'reports:independence',
				'reports:projection',
				'portfolio:goal-save',
				'reports:goal-overview',
			])
				ipcMain.removeHandler(name);
			ipcMain.handle('session:get', () => state);
			ipcMain.handle(
				'reports:expenses',
				(_, year: number, month: number | null) => ({
					data: {
						...data.expenses,
						year,
						month,
						categories: month === null ? data.expenses.categories : [],
						tags: month === null ? data.expenses.tags : [],
					},
					issue: null,
				}),
			);
			ipcMain.handle('reports:work-income', (_, year: number) => ({
				data: {
					...data.income,
					year,
					items: year === data.year ? data.income.items : [],
				},
				issue: null,
			}));
			ipcMain.handle('reports:work-reports', (_, page: number) => ({
				data: {
					...data.list,
					page,
					hasMore: page === 1,
					items: page === 1 ? data.list.items : [],
				},
				issue: null,
			}));
			ipcMain.handle('reports:work-report', (_, id: string) =>
				id === data.detail.report.id
					? { data: data.detail, issue: null }
					: { data: null, issue: 'server' },
			);
			let saved: IndependenceInput | null = null;
			const id = '24d05357-b5ad-443d-bc99-9ff097745350';
			ipcMain.handle('reports:independence', (_, goalId: string | null) => ({
				data: { ...data.defaults, saved: goalId === id ? saved : null },
				issue: null,
			}));
			ipcMain.handle(
				'reports:projection',
				(_, scenario: IndependenceInput) => ({
					data: {
						...data.projection,
						summary: {
							...data.projection.summary,
							withdrawalRatePercentage: scenario.withdrawalRatePercentage,
						},
					},
					issue: null,
				}),
			);
			ipcMain.handle('portfolio:goal-save', (_, input: GoalInput) => {
				if (input.id === null) saved = input.scenario ?? null;
				const item = data.goals.items[0]!;
				item.goal = { ...item.goal, ...input, id, hasScenario: saved !== null };
				data.goals.items = [item];
				data.goals.monthly = [];
				data.goals.year = Number(input.endDate.slice(0, 4));
				data.goals.years = [data.goals.year];
				return { id, queued: null, issue: null };
			});
			ipcMain.handle('reports:goal-overview', (_, year: number | null) =>
				year === data.goals.year
					? { data: data.goals, issue: null }
					: { data: null, issue: 'server' },
			);
			let reads = 0;
			ipcMain.handle('reports:taxes', (_, year: number) => {
				if (year !== data.year)
					return {
						data: {
							...data.taxes,
							year,
							latestStatus: null,
							snapshot: null,
							processedAt: null,
						},
						issue: null,
					};
				return reads++ === 0
					? { data: { ...data.taxes, year }, issue: null }
					: { data: null, issue: 'network' };
			});
			BrowserWindow.getAllWindows()[0]!.webContents.send(
				'session:changed',
				state,
			);
		}, fixtures);
		const category = main.getByRole('button', { name: /Hypermarket/ });
		await expect(category).toBeVisible();
		await capture('expenses');
		await main.getByLabel('Včetně investic').check();
		await main.getByLabel('Hledat v platbách').fill('Jízdenky');
		await expect(main.getByRole('cell', { name: /Jízdenky/ })).toBeVisible();
		await main.getByLabel('Bankovní účet').selectOption('Investiční (Demo)');
		await expect(
			main.getByText('Výběru neodpovídají žádné platby.'),
		).toBeVisible();
		await main.getByRole('button', { name: 'Zrušit filtr' }).click();
		await main.getByRole('button', { name: /Dovolená/ }).click();
		await expect(main.getByRole('button', { name: /Bydlení/ })).toHaveCount(0);
		await category.click();
		await expect(main.getByRole('cell', { name: /Potraviny/ })).toBeVisible();
		await expect(main.getByRole('cell', { name: /850,00/ })).toBeVisible();
		await main.getByRole('button', { name: 'Zrušit filtr' }).click();
		await main.getByLabel('Měsíc', { exact: true }).selectOption('2');
		await expect(main.getByText(/nejsou zaúčtované/)).toBeVisible();
		await open('Příjmy z práce');
		await expect(main.getByText(/19,5 h celkem/)).toBeVisible();
		const monday = main.getByRole('button', { name: 'po 15.' });
		await monday.click();
		await expect(main.getByText('2 h 10 min denně')).toBeVisible();
		await monday.click();
		await expect(main.getByText('1 h 57 min denně')).toBeVisible();
		await capture('income');
		await main.getByRole('button', { name: 'Všechny (12)' }).click();
		await expect(main.getByText('Ø / pracovní den')).toBeVisible();
		await main.getByRole('button', { name: 'Kalkulačka', exact: true }).click();
		await main.getByRole('button', { name: 'Za měsíc' }).click();
		await main.getByRole('button', { name: '150 h', exact: true }).click();
		await expect(
			main.getByText('150 000 Kč', { exact: true }).first(),
		).toBeVisible();
		await main.getByRole('button', { name: 'Hodiny', exact: true }).click();
		await main.getByLabel('Zkusit cílový příjem v Kč').fill('90000');
		await expect(main.getByText('Cíl je splněn.')).toBeVisible();
		await main.getByRole('button', { name: 'Předchozí rok' }).click();
		await expect(main.getByText(/zatím nemáte evidované/)).toBeVisible();
		await open('Pracovní přehledy');
		await main.getByRole('button', { name: 'Další stránka' }).click();
		await expect(main.getByText(/žádné pracovní přehledy/)).toBeVisible();
		await main.getByRole('button', { name: 'Předchozí stránka' }).click();
		await main
			.getByRole('button', { name: /Otevřít přehled/ })
			.last()
			.click();
		await expect(main.getByRole('alert')).toBeVisible();
		await main.getByRole('button', { name: 'Zpět na přehledy' }).click();
		await main
			.getByRole('button', { name: /Otevřít přehled/ })
			.first()
			.click();
		await expect(main.getByText(/Řazení výsledků/)).toBeVisible();
		await expect(main.getByText(/V pátek jsem/)).toBeVisible();
		await capture('standup');
		await open('Finanční nezávislost');
		const create = main.getByRole('button', {
			name: 'Vytvořit cíl ze scénáře',
		});
		await expect(create).toBeEnabled();
		await expect(main.getByText('3 r. 4 měs.')).toHaveCount(2);
		await capture('independence');
		await main.getByLabel('Roční výběr (%)').fill('0');
		await expect(create).toBeDisabled();
		await main.getByLabel('Roční výběr (%)').fill('3,75');
		await expect(create).toBeDisabled();
		await main.getByRole('button', { name: 'Přepočítat' }).click();
		await expect(main.getByText(/3,75.*vlastní/)).toBeVisible();
		await create.click();
		const dialog = page.getByRole('dialog');
		await expect(dialog.getByLabel('Typ cíle')).toBeDisabled();
		await expect(dialog.getByLabel('Konec')).toHaveValue('2029-10-15');
		await dialog.getByRole('button', { name: 'Vytvořit cíl' }).click();
		await expect(main.getByLabel('Rok ukončení')).toHaveValue('2029');
		await main.getByRole('button', { name: 'Upravit cíl' }).click();
		await dialog.getByLabel('Název cíle').fill('Nová rezerva');
		await dialog.getByRole('button', { name: 'Uložit změny' }).click();
		await expect(
			main.getByRole('heading', { name: 'Nová rezerva' }),
		).toBeVisible();
		await main.getByRole('link', { name: 'Otevřít scénář' }).click();
		await expect(main.getByLabel('Roční výběr (%)')).toHaveValue('3,75');
		await main
			.getByRole('button', { name: 'Hodnoty z trackeru', exact: true })
			.click();
		await expect(main.getByLabel('Roční výběr (%)')).toHaveValue('4');
		await main.getByRole('button', { name: 'Původní scénář' }).click();
		await expect(main.getByLabel('Roční výběr (%)')).toHaveValue('3,75');
		await create.click();
		await dialog.getByLabel('Název cíle').fill('Další scénář');
		await dialog.getByRole('button', { name: 'Vytvořit cíl' }).click();
		await main
			.getByRole('button', { name: 'Vytvořit cíl', exact: true })
			.click();
		await dialog.getByLabel('Typ cíle').selectOption('monthly_income');
		await expect(
			dialog.getByLabel('Opakování').getByRole('option'),
		).toHaveCount(3);
		await dialog.getByLabel('Název cíle').fill('Měsíční plán');
		await dialog.getByLabel('Cílová hodnota (Kč)').fill('112500');
		await dialog.getByLabel('Opakování').selectOption('monthly');
		await dialog.getByRole('button', { name: 'Vytvořit cíl' }).click();
		await expect(
			main.getByRole('heading', { name: 'Měsíční plán' }),
		).toBeVisible();
		await expect(
			main.getByRole('link', { name: 'Otevřít scénář' }),
		).toHaveCount(0);
		await open('Nastavení');
		await main.getByRole('button', { name: 'Tmavý' }).click();
		await app.evaluate(({ BrowserWindow }) =>
			BrowserWindow.getAllWindows()[0]!.setSize(920, 640),
		);
		await expect.poll(() => page.evaluate(() => window.innerWidth)).toBe(920);
		await open('Finanční nezávislost');
		await expect(create).toBeEnabled();
		await capture('independence-small');
		await open('Daně a odvody');
		await expect(main.getByText(/Nový výpočet čeká/)).toBeVisible();
		await expect(main.getByText(/Přeplatek 5\s000/)).toBeVisible();
		await capture('taxes-small');
		await main.getByRole('button', { name: 'Obnovit' }).click();
		await expect(main.getByRole('alert')).toContainText(
			'posledního úspěšného načtení',
		);
		await expect(main.getByText(/Přeplatek 5\s000/)).toBeVisible();
		await main.getByRole('button', { name: 'Předchozí rok' }).click();
		await expect(
			main.getByText(/není k dispozici dokončený přehled/),
		).toBeVisible();
		await expect(main.getByText(/Přeplatek 5\s000/)).toHaveCount(0);
		await open('Přehled výdajů');
		await category.click();
		await capture('expenses-small');
		expect(errors).toEqual([]);
	} finally {
		try {
			await app?.close();
		} finally {
			await rm(userData, { recursive: true, force: true });
		}
	}
});
