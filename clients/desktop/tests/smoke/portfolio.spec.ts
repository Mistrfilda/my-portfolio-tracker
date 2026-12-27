import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import {
	_electron as electron,
	expect,
	test,
	type ElectronApplication,
} from '@playwright/test';
import { portuFixture } from '../fixtures/assets';
import { dashboardFixture } from '../fixtures/dashboard';
import { stocksFixture } from '../fixtures/stocks';
import { calendarFixture } from '../fixtures/reports';
import { valuationsFixture } from '../fixtures/research';
import {
	announcements,
	scenarios,
	detail,
	options,
	purchase,
	first,
	second,
	fundamentals,
} from '../fixtures/insights';
import type { AnnouncementQuery } from '../../src/shared/insights';
import type { EstimateInput, ScenarioInput } from '../../src/shared/portfolio';

test('explores scenarios and fundamentals and records portfolio changes in isolation', async () => {
	const userData = await mkdtemp(join(tmpdir(), 'portfolio-desktop-entries-'));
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
		const main = page.locator('main');
		const open = (name: string) =>
			page
				.getByRole('navigation')
				.getByRole('link', { name, exact: true })
				.click();
		const button = (name: string) =>
			main.getByRole('button', { name, exact: true });
		const dialog = page.getByRole('dialog');
		const capture = async (name: string) => {
			if (await dialog.isVisible())
				expect(
					await dialog.evaluate(
						(el) =>
							el.scrollWidth <= el.clientWidth &&
							el.scrollHeight <= el.clientHeight,
					),
				).toBe(true);
			expect(
				await main.evaluate((el) => el.scrollWidth <= el.clientWidth),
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
		expect(
			await page.evaluate(
				(data) => window.desktop!.portfolio.purchase(data),
				purchase,
			),
		).toEqual({ positionId: null, issue: 'session' });
		await expect(
			page.evaluate(() => window.desktop!.reports.forecast('../wrong')),
		).rejects.toThrow();
		await expect(
			page.evaluate(
				(data) => window.desktop!.portfolio.purchase({ ...data, pieces: 0 }),
				purchase,
			),
		).rejects.toThrow();
		const stocks = stocksFixture();
		stocks.items[0]!.stock.id = first;
		const portu = portuFixture();
		const responses = {
			'stocks:get': stocks,
			'reports:portu': portu,
			'reports:order-options': options,
			'reports:dividends': calendarFixture(),
			'reports:forecasts': scenarios,
			'reports:fundamentals': fundamentals,
			'reports:valuations': valuationsFixture(),
		};
		await app.evaluate(
			({ ipcMain, BrowserWindow }, data) => {
				const state = {
					revision: 100,
					status: 'signed-in',
					user: { id: 'fixture', name: 'Test Investor', username: 'test' },
					issue: null,
					connection: { name: 'Test', serverUrl: 'https://example.test' },
				};
				const writes: unknown[] = [];
				Reflect.set(globalThis, 'portfolioTestWrites', writes);
				for (const channel of [
					'session:get',
					'dashboard:get',
					'reports:announcements',
					'reports:forecast',
				])
					ipcMain.removeHandler(channel);
				ipcMain.handle('session:get', () => state);
				ipcMain.handle('dashboard:get', () => data.dashboard);
				for (const [channel, view] of Object.entries(data.responses)) {
					ipcMain.removeHandler(channel);
					ipcMain.handle(channel, () => ({ data: view, issue: null }));
				}
				ipcMain.handle('reports:forecast', (_, id: string) => ({
					data: {
						...data.detail,
						scenario: data.responses['reports:forecasts'].items.find(
							(item) => item.id === id,
						),
					},
					issue: null,
				}));
				const scenarios = data.responses['reports:forecasts'].items;
				for (const name of [
					'scenario-save',
					'estimate-save',
					'scenario-default',
					'scenario-recalculate',
					'scenarios-recalculate',
				])
					ipcMain.removeHandler('portfolio:' + name);
				ipcMain.handle('portfolio:scenario-save', (_, input: ScenarioInput) => {
					const id = input.id ?? 'new-scenario';
					const scenario = {
						...scenarios[0]!,
						...input,
						id,
						trend: input.trendCode,
						isDefault: false,
					};
					if (input.id)
						scenarios[scenarios.findIndex((item) => item.id === id)] = scenario;
					else scenarios.push(scenario);
					return { id, issue: null, queued: false };
				});
				ipcMain.handle('portfolio:estimate-save', (_, input: EstimateInput) => {
					const row = data.detail.records.find(
						(row) => row.recordId === input.recordId,
					);
					if (!row) throw new Error('Unknown estimate.');
					Object.assign(row, input);
					return { id: input.scenarioId, issue: null, queued: true };
				});
				ipcMain.handle('portfolio:scenario-default', (_, id: string) => {
					for (const item of scenarios) item.isDefault = item.id === id;
					return { id, issue: null, queued: null };
				});
				ipcMain.handle('portfolio:scenario-recalculate', (_, id: string) => {
					// The first refresh still sees the previous calculation.
					const scenario = scenarios.find((item) => item.id === id)!;
					setTimeout(() => {
						scenario.calculatedAt = '2026-12-10T12:00:00Z';
					}, 500);
					return { id, issue: null, queued: true };
				});
				ipcMain.handle('portfolio:scenarios-recalculate', () => ({
					id: null,
					issue: null,
					queued: true,
				}));
				ipcMain.handle(
					'reports:announcements',
					(_, query: AnnouncementQuery) => ({
						data: {
							...data.announcements,
							page: query.page,
							hasMore: query.page === 1,
							items: query.filter === 'held' ? [] : data.announcements.items,
						},
						issue: null,
					}),
				);
				for (const channel of [
					'portfolio:purchase',
					'portfolio:sale',
					'portfolio:portu-value',
				]) {
					ipcMain.removeHandler(channel);
					ipcMain.handle(channel, (_, payload: unknown) => {
						writes.push({ channel, payload });
						if (channel === 'portfolio:sale')
							data.responses['stocks:get'].items[0]!.positions.shift();
						return { positionId: 'fixture', issue: null };
					});
				}
				BrowserWindow.getAllWindows()[0]!.webContents.send(
					'session:changed',
					state,
				);
			},
			{ responses, dashboard: dashboardFixture(), announcements, detail },
		);
		await open('Dividendy');
		await button('Predikce').click();
		await main.getByLabel('Scénář').selectOption(second);
		await expect(
			main.getByRole('heading', { name: /Optimistický/ }),
		).toBeVisible();
		await main.getByRole('button', { name: /Bře/ }).click();
		await expect(main.getByText('Potvrzeno', { exact: true })).toBeVisible();
		await main.locator('summary').filter({ hasText: 'Česká energie' }).click();
		await expect(main.getByText('Na akcii', { exact: true })).toBeVisible();
		await capture('forecast');
		await button('Upravit odhad').click();
		await expect(dialog.getByLabel('Hrubá celkem')).toHaveValue('2');
		await dialog
			.getByRole('button', { name: 'Obnovit automatický odhad' })
			.click();
		await expect(dialog.getByLabel('Hrubá celkem')).toHaveValue('');
		await dialog.getByLabel('Čistá dividenda').fill('-1');
		const submit = dialog.getByRole('button', { name: 'Uložit a přepočítat' });
		await expect(submit).toBeDisabled();
		await dialog.getByLabel('Čistá dividenda').fill('0,85');
		await dialog.getByLabel('Hrubá celkem').fill('0');
		await capture('estimate');
		await submit.click();
		await expect(main.getByText(/Vlastní čistá · 0,8500/)).toBeVisible();
		await expect(main.getByText(/Mimořádná hrubá · 0,0000/)).toBeVisible();
		await button('Nový scénář').click();
		await dialog.getByLabel('Trend').selectOption('pessimistic_15');
		await capture('create-scenario');
		await dialog.getByRole('button', { name: 'Vytvořit a vypočítat' }).click();
		await expect(main.getByLabel('Scénář')).toHaveValue('new-scenario');
		await expect(main.getByRole('alert')).toContainText('Změny byly uloženy');
		await button('Upravit trend').click();
		await expect(dialog.getByLabel('Rok')).toBeDisabled();
		await dialog.getByLabel('Trend').selectOption('pessimistic_30');
		await submit.click();
		await expect(
			main.getByRole('heading', { name: /pessimistic_30/ }),
		).toBeVisible();
		await button('Nastavit jako výchozí').click();
		await dialog.getByRole('button', { name: 'Nastavit jako výchozí' }).click();
		await expect(main.getByText('Výchozí scénář byl nastaven.')).toBeVisible();
		await button('Přepočítat').click();
		await dialog.getByRole('button', { name: 'Přepočítat' }).click();
		await expect(main.getByText(/Zobrazené částky jsou z/)).toBeVisible();
		await expect(main.getByText('Přepočet byl dokončen.')).toBeVisible({
			timeout: 8000,
		});
		await expect(main.getByText(/Zobrazené částky jsou z/)).toHaveCount(0);
		await button('Přepočítat všechny').click();
		await dialog.getByRole('button', { name: 'Přepočítat všechny' }).click();
		await expect(
			main.getByText('Přepočet byl zařazen do fronty.'),
		).toBeVisible();
		await button('Oznámené').click();
		await expect(main.getByText('Mimořádná')).toBeVisible();
		await button('Další stránka').click();
		await expect(main.getByText('Strana 2')).toBeVisible();
		await button('V portfoliu').click();
		await expect(main.getByText(/Pro zvolené filtry/)).toBeVisible();
		await open('Valuace');
		await button('Fundamenty').click();
		await button('Tržní kapitalizace').click();
		await expect(main.locator('tbody tr').first()).toContainText('EXM');
		await button('V Kč').click();
		await expect(main.locator('tbody tr').first()).toContainText(/23\s000/);
		await capture('comparison');
		await main.getByLabel('Skupina ukazatelů').selectOption('Hospodaření');
		await expect(main.getByText(/8,25\s%/)).toBeVisible();
		await open('Akcie a pozice');
		await button('Přidat pozici').click();
		await dialog.getByLabel('Hledat akcii').fill('EXM');
		await dialog
			.getByRole('combobox', { name: 'Akcie', exact: true })
			.selectOption(first);
		await dialog.getByLabel('Datum nákupu').fill(purchase.date);
		await dialog.getByLabel('Počet kusů').fill('4');
		await dialog.getByLabel('Cena za kus').fill('12,25');
		await dialog.getByLabel('Zadat celkovou částku u brokera').check();
		await dialog.getByLabel('Zaplaceno u brokera').fill('1040');
		await capture('purchase');
		await dialog.getByRole('button', { name: 'Uložit nákup' }).click();
		await expect(main.getByText('Nákup byl uložen.')).toBeVisible();
		await main
			.getByRole('button', { name: /Uzavřít pozici EXM/ })
			.first()
			.click();
		await dialog.getByLabel('Datum prodeje').fill('2026-10-25');
		await dialog.getByLabel('Prodejní cena za kus').fill('120,45');
		await dialog.getByLabel('Přijato od brokera').fill('11000');
		const close = dialog.getByRole('button', { name: 'Uzavřít pozici' });
		await expect(close).toBeDisabled();
		await dialog.getByLabel(/Potvrzuji uzavření/).check();
		await capture('sale');
		await close.click();
		await expect(main.getByText('Pozice byla uzavřena.')).toBeVisible();
		await expect(
			main.getByRole('button', { name: /Uzavřít pozici EXM/ }),
		).toHaveCount(1);
		await app.evaluate(({ BrowserWindow }) =>
			BrowserWindow.getAllWindows()[0]!.setSize(920, 640),
		);
		await open('Portu');
		await expect(button('Aktualizovat hodnotu')).toBeEnabled();
		await button('Aktualizovat hodnotu').click();
		await dialog.getByLabel('Datum záznamu').fill('2025-10-01');
		await expect(dialog.getByLabel('Hodnota portfolia')).toHaveValue('10000');
		await dialog.getByLabel('Hodnota portfolia').fill('10250,45');
		await expect(
			dialog.getByLabel(/Aktualizovat i aktuální/),
		).not.toBeChecked();
		const replace = dialog.getByRole('button', { name: 'Přepsat hodnotu' });
		await expect(replace).toBeDisabled();
		await dialog.getByLabel('Přepsat existující záznam').check();
		await capture('portu');
		await replace.click();
		await expect(main.getByText('Hodnota Portu byla uložena.')).toBeVisible();
		expect(
			await app.evaluate(() => Reflect.get(globalThis, 'portfolioTestWrites')),
		).toEqual([
			{ channel: 'portfolio:purchase', payload: purchase },
			{
				channel: 'portfolio:sale',
				payload: {
					positionId: 'position-tech-1',
					stockId: first,
					pieces: 4,
					pricePerPiece: 120.45,
					date: '2026-10-25',
					currency: 'USD',
					brokerTotal: { amount: 11000, currency: 'CZK' },
				},
			},
			{
				channel: 'portfolio:portu-value',
				payload: {
					positionId: 'growth',
					date: '2025-10-01',
					currency: 'CZK',
					currentValue: 10250.45,
					investedAmount: 10000,
					previous: { currentValue: 10000, investedAmount: 10000 },
					updatePosition: false,
				},
			},
		]);
		await open('Dividendy');
		await button('Oznámené').click();
		await expect(main.getByText('Mimořádná')).toBeVisible();
		await capture('announcements-small');
		expect(
			await main.locator('table').evaluate((table) => {
				const container = table.parentElement!;
				return container.scrollWidth <= container.clientWidth;
			}),
		).toBe(true);
		expect(errors).toEqual([]);
	} finally {
		try {
			await app?.close();
		} finally {
			await rm(userData, { recursive: true, force: true });
		}
	}
});
