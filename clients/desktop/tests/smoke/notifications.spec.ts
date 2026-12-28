import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import {
	_electron as electron,
	expect,
	test,
	type ElectronApplication,
} from '@playwright/test';

test('notification history is independent of banners and scoped to the current account', async () => {
	const userData = await mkdtemp(join(tmpdir(), 'portfolio-notifications-'));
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
		const more = main.getByRole('button', { name: 'Načíst starší oznámení' });
		const dividend = main.getByRole('link', { name: /Nová dividenda/ });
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
		await open('Oznámení');
		await expect(
			main.getByRole('button', { name: 'Přihlásit se' }),
		).toBeVisible();
		expect(
			await page.evaluate(() => window.desktop!.notifications.history(null)),
		).toEqual({ data: null, issue: 'session' });
		await expect(
			page.evaluate(() => window.desktop!.notifications.history('x&limit=1')),
		).rejects.toThrow();

		await application.evaluate(({ ipcMain, BrowserWindow }) => {
			const generatedAt = '2026-12-28T15:15:00+01:00';
			const latest = [
				{
					id: '1',
					createdAt: '2026-12-28T14:10:00+01:00',
					target: 'dividends',
					title: 'Nová dividenda',
					body: 'Acme oznámila dividendu 1,25 USD na akcii.',
				},
				{
					id: '2',
					createdAt: '2026-12-28T12:50:00+01:00',
					target: 'goals',
					title: 'Milník cíle portfolia',
					body: 'Dosáhli jste 75 % cílové hodnoty portfolia.',
				},
				{
					id: '3',
					createdAt: '2026-12-27T18:35:00+01:00',
					target: 'overview',
					title: 'Výrazné pohyby cen',
					body: 'Za 7 dní · Beta −5,00 % · Acme +3,00 %',
				},
			];
			const older = [
				{
					id: '4',
					createdAt: '2026-12-27T15:05:00+01:00',
					target: 'portu',
					title: 'Vývoj Portu',
					body: 'Za 30 dní · Dlouhodobé portfolio +3,75 %',
				},
				{
					id: '5',
					createdAt: '2026-12-26T14:00:00+01:00',
					target: 'stocks',
					title: 'Růst ceny',
					body: 'Akcie Acme vzrostla o 4,25 %.',
				},
			];
			let failed = false;
			ipcMain.removeHandler('notifications:history');
			ipcMain.handle('notifications:history', (_, cursor: string | null) => {
				if (cursor === null)
					return {
						data: { generatedAt, items: latest, nextCursor: 'older' },
						issue: null,
					};
				if (cursor !== 'older') throw new Error('Unexpected cursor.');
				if (!failed) {
					failed = true;
					return { data: null, issue: 'network' };
				}
				return {
					data: { generatedAt, items: older, nextCursor: null },
					issue: null,
				};
			});
			BrowserWindow.getAllWindows()[0]!.webContents.send('session:changed', {
				revision: 100,
				status: 'signed-in',
				user: { id: 'fixture', name: 'Test Investor', username: 'test' },
				issue: null,
				connection: { name: 'Test', serverUrl: 'https://example.test' },
			});
		});
		await expect(dividend).toBeVisible();
		await expect(main.getByRole('listitem')).toHaveCount(3);
		await more.click();
		await expect(main.getByRole('alert')).toContainText('Server není dostupný');
		await expect(dividend).toBeVisible();
		await more.click();
		await expect(main.getByRole('listitem')).toHaveCount(5);
		await expect(main.getByRole('alert')).toHaveCount(0);
		await expect(more).toHaveCount(0);
		await expect(main.getByRole('heading', { level: 2 })).toHaveCount(3);
		await capture('notifications');
		await dividend.click();
		await expect(nav.getByRole('link', { name: 'Dividendy' })).toHaveAttribute(
			'aria-current',
			'page',
		);
		await open('Nastavení');
		await main.getByRole('button', { name: 'Tmavý' }).click();
		await application.evaluate(({ BrowserWindow }) =>
			BrowserWindow.getAllWindows()[0]!.setSize(920, 640),
		);
		await expect.poll(() => page.evaluate(() => window.innerWidth)).toBe(920);
		await open('Oznámení');
		await expect(dividend).toBeVisible();
		await capture('notifications-small');
		await application.evaluate(({ ipcMain }) => {
			ipcMain.removeHandler('notifications:history');
			ipcMain.handle('notifications:history', () => ({
				data: null,
				issue: 'server',
			}));
		});
		await main.getByRole('button', { name: 'Obnovit' }).click();
		await expect(main.getByRole('alert')).toContainText(
			'posledního úspěšného načtení',
		);
		await expect(dividend).toBeVisible();
		await application.evaluate(({ ipcMain, BrowserWindow }) => {
			ipcMain.removeHandler('notifications:history');
			ipcMain.handle('notifications:history', () => ({
				data: {
					generatedAt: '2026-12-28T15:16:00+01:00',
					items: [],
					nextCursor: null,
				},
				issue: null,
			}));
			BrowserWindow.getAllWindows()[0]!.webContents.send('session:changed', {
				revision: 101,
				status: 'signed-in',
				user: { id: 'other', name: 'Other Investor', username: 'other' },
				issue: null,
				connection: { name: 'Test', serverUrl: 'https://example.test' },
			});
		});
		await expect(main.getByText('Zatím nemáte žádná oznámení')).toBeVisible();
		await expect(dividend).toHaveCount(0);
		await expect(main.getByRole('alert')).toHaveCount(0);
		expect(errors).toEqual([]);
	} finally {
		try {
			await application?.close();
		} finally {
			await rm(userData, { recursive: true, force: true });
		}
	}
});
