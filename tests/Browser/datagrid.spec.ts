import { expect, test } from '@playwright/test';

import { watchFrontendErrors } from './support/consoleErrors';
import { login } from './support/login';

test('stock asset filters restore matching rows after removing just one filter', async ({ page }) => {
	await login(page);
	const frontendErrors = watchFrontendErrors(page);

	try {
		await page.goto('stock-asset/');
		const table = page.getByRole('table');
		const exchangeColumn = await table.getByRole('columnheader', { name: 'Burza' })
			.evaluate((cell: HTMLTableCellElement) => cell.cellIndex + 1);
		const exchanges = table.locator(`tbody td:nth-child(${exchangeColumn})`);
		await expect(exchanges.first()).toBeVisible();
		const initialExchanges = (await exchanges.allInnerTexts()).map((value) => value.trim());
		const exchange = initialExchanges[0];
		const originalDocument = await page.locator('html').elementHandle();

		await page.getByRole('button', { name: 'Filtry', exact: true }).click();
		const tickerInput = page.getByRole('textbox', { name: 'Ticker' });
		const exchangeSelect = page.getByRole('combobox', { name: 'Burza' });
		await tickerInput.fill('No matching ticker in this grid');
		await exchangeSelect.fill(exchange);
		await page.getByRole('option', { name: exchange, exact: true }).click();
		await page.getByRole('button', { name: 'Použít filtry' }).click();

		const removeExchange = page.getByRole('link', { name: 'Odebrat filtr Burza' });
		await expect(removeExchange).toContainText(exchange);
		await expect(table.getByRole('cell', { name: 'Nebyly nalezeny žádné výsledky' })).toBeVisible();
		await page.getByRole('link', { name: 'Odebrat filtr Ticker' }).click();

		await expect(tickerInput).toHaveValue('');
		await expect(exchangeSelect).toHaveValue(exchange);
		await expect(removeExchange).toBeVisible();
		await expect(exchanges.first()).toBeVisible();
		await expect(exchanges).toHaveText(Array(await exchanges.count()).fill(exchange));

		await page.getByRole('link', { name: 'Resetovat', exact: true }).click();
		await expect(removeExchange).toBeHidden();
		await expect(exchangeSelect).toHaveValue('Vše');
		await expect(exchanges).toHaveText(initialExchanges);
		expect(await originalDocument!.evaluate((element) => element.isConnected)).toBe(true);
		frontendErrors.assertNoErrors();
	} finally {
		frontendErrors.dispose();
	}
});

test('stock asset remembers filters, sorting and columns after editing and reloading', async ({ page }) => {
	await login(page);
	const frontendErrors = watchFrontendErrors(page);

	try {
		await page.goto('stock-asset/');

		const ticker = (await page.locator('tbody tr').first().locator('td').nth(1).innerText()).trim();

		await page.getByRole('button', { name: 'Filtry' }).click();
		await page.locator('input[name$="dg_fi_ticker"]').fill(ticker);
		await page.getByRole('button', { name: 'Použít filtry' }).click();

		await expect(page.getByText(`Ticker: ${ticker}`, { exact: true })).toBeVisible();
		await expect(page.locator('tbody tr').first()).toContainText(ticker);

		const dataSourceHeader = page.getByRole('columnheader', { name: 'Zdroj dat' });
		await expect(dataSourceHeader).toBeHidden();

		await page.getByRole('button', { name: 'Sloupce', exact: true }).click();
		await page.getByRole('group', { name: 'Zobrazené sloupce' }).getByLabel('Zdroj dat').check();
		await expect(page.getByRole('group', { name: 'Zobrazené sloupce' }).getByLabel('Zdroj dat')).toBeEnabled();
		await page.getByRole('button', { name: 'Sloupce', exact: true }).click();
		await expect(dataSourceHeader).toBeVisible();

		await page.getByRole('columnheader', { name: 'Jméno' }).getByRole('link').click();
		await expect(dataSourceHeader).toBeVisible();

		await expect(page.getByRole('columnheader', { name: 'Jméno' })).toHaveAttribute('aria-sort', 'descending');
		await page.getByRole('link', { name: 'Editovat', exact: true }).first().click();
		await expect(page).toHaveURL(/stock-asset-edit/);
		await page.getByRole('link', { name: 'Akcie', exact: true }).click();

		await expect(page.getByText(`Ticker: ${ticker}`, { exact: true })).toBeVisible();
		await expect(dataSourceHeader).toBeVisible();
		await expect(page.getByRole('columnheader', { name: 'Jméno' })).toHaveAttribute('aria-sort', 'descending');
		await page.getByRole('button', { name: /^Filtry/ }).click();
		await expect(page.locator('input[name$="dg_fi_ticker"]')).toHaveValue(ticker);

		await page.reload();
		await expect(dataSourceHeader).toBeVisible();
		await expect(page.getByText(`Ticker: ${ticker}`, { exact: true })).toBeVisible();

		await page.getByRole('link', { name: 'Zrušit vše', exact: true }).click();
		await expect(page.getByText(`Ticker: ${ticker}`, { exact: true })).toBeHidden();
		await page.goto('stock-asset/');
		await expect(page.getByText(`Ticker: ${ticker}`, { exact: true })).toBeHidden();
		await expect(dataSourceHeader).toBeVisible();

		await page.getByRole('button', { name: 'Sloupce', exact: true }).click();
		await page.getByRole('button', { name: 'Výchozí sloupce' }).click();
		await expect(page.getByRole('group', { name: 'Zobrazené sloupce' }).getByLabel('Zdroj dat')).toBeEnabled();
		await page.reload();
		await expect(dataSourceHeader).toBeHidden();

		frontendErrors.assertNoErrors();
	} finally {
		frontendErrors.dispose();
	}
});

test('stock position supports status filter and compact mobile cards', async ({ page }) => {
	await login(page);
	const frontendErrors = watchFrontendErrors(page);

	try {
		await page.goto('stock-position/');

		await page.getByRole('button', { name: 'Filtry' }).click();
		await page.getByRole('combobox', { name: 'Stav pozice' }).click();
		await page.getByRole('option', { name: 'Otevřené', exact: true }).click();
		await page.getByRole('button', { name: 'Použít filtry' }).click();

		await expect(page.getByText('Stav pozice: Otevřené', { exact: true })).toBeVisible();

		await page.getByRole('link', { name: 'Odebrat filtr Stav pozice' }).click();
		await expect(page.getByText('Stav pozice: Otevřené', { exact: true })).toBeHidden();

		await page.setViewportSize({ width: 390, height: 844 });

		const mobileGrid = page.locator('ul.sm\\:hidden[role="list"]');
		await expect(mobileGrid).toBeVisible();
		await expect(mobileGrid.getByText('Akcie', { exact: true }).first()).toBeVisible();
		await expect(mobileGrid.getByText('Zisk/ztráta v %', { exact: true }).first()).toBeVisible();
		await expect(mobileGrid.getByText('Konečná cena za kus', { exact: true })).toHaveCount(0);
		await expect(mobileGrid.getByText('Aktuální hodnota pozice', { exact: true })).toHaveCount(0);

		frontendErrors.assertNoErrors();
	} finally {
		frontendErrors.dispose();
	}
});

test('Portu position grid keeps key values visible and moves secondary data to column selection', async ({ page }) => {
	await login(page);
	const frontendErrors = watchFrontendErrors(page);

	try {
		await page.goto('portu-position/positions/9c88789f-cfaa-480e-babb-aa4df75a9671');

		const grid = page.locator('div[x-data^="datagrid("]').first();
		await expect(grid.getByRole('button', { name: 'Sloupce', exact: true })).toBeVisible();
		await expect(grid.getByRole('columnheader', { name: 'Datum vzniku' })).toBeVisible();
		await expect(grid.getByRole('columnheader', { name: 'Celková investovaná částka' })).toBeVisible();
		await expect(grid.getByRole('columnheader', { name: 'Aktuální hodnota pozice' })).toBeVisible();
		await expect(grid.getByRole('columnheader', { name: 'Zisk/ztráta v %' })).toBeVisible();
		await expect(grid.getByRole('columnheader', { name: 'Úvodní vklad' })).toBeHidden();

		await expect(grid.getByRole('link', { name: 'Editovat', exact: true }).first()).toBeVisible();
		await grid.getByRole('button', { name: 'Další akce' }).first().click();
		await expect(grid.getByRole('menuitem', { name: 'Hodnoty portfolia' }).first()).toBeVisible();
		await page.keyboard.press('Escape');
		await grid.getByRole('link', { name: 'Editovat', exact: true }).first().click({ trial: true });

		await page.setViewportSize({ width: 390, height: 844 });
		const mobileGrid = grid.locator('ul.sm\\:hidden[role="list"]');
		await expect(mobileGrid).toBeVisible();
		await expect(mobileGrid.getByText('Datum vzniku', { exact: true }).first()).toBeVisible();
		await expect(mobileGrid.getByText('Úvodní vklad', { exact: true })).toHaveCount(0);
		await expect(mobileGrid.getByText('Měsíční vklad', { exact: true })).toHaveCount(0);

		frontendErrors.assertNoErrors();
	} finally {
		frontendErrors.dispose();
	}
});

test('dividend grid uses compact dates and status badges without saturated row backgrounds', async ({ page }) => {
	await login(page);
	const frontendErrors = watchFrontendErrors(page);

	try {
		await page.goto('stock-asset-dividend-record/');

		const grid = page.locator('div[x-data^="datagrid("]').first();
		await expect(grid.getByRole('button', { name: 'Sloupce', exact: true })).toBeVisible();
		await expect(grid.getByRole('columnheader', { name: 'Ex date' })).toBeVisible();
		await expect(grid.getByRole('columnheader', { name: 'Celková hodnota po zdanění' })).toBeVisible();
		await expect(grid.getByRole('columnheader', { name: 'Stav' })).toBeVisible();
		await expect(grid.getByRole('columnheader', { name: 'Datum vyplacení' })).toBeHidden();
		await expect(grid.getByRole('columnheader', { name: 'Celková hodnota před zdaněním' })).toBeHidden();

		const firstRow = grid.locator('tbody tr').first();
		await expect(firstRow).not.toHaveClass(/bg-(blue|emerald)-300/);
		await expect(firstRow.locator('td').nth(1)).toHaveText(/^\s*\d{4}-\d{2}-\d{2}\s*$/);
		await expect(firstRow.getByText(/Očekávaná|Vyplacená/)).toBeVisible();

		await page.setViewportSize({ width: 390, height: 844 });
		const mobileGrid = grid.locator('ul.sm\\:hidden[role="list"]');
		await expect(mobileGrid.getByText('Stav', { exact: true }).first()).toBeVisible();
		await expect(mobileGrid.getByText('Datum vyplacení', { exact: true })).toHaveCount(0);
		await expect(mobileGrid.getByText('Počet držených akcií (ex date)', { exact: true })).toHaveCount(0);

		frontendErrors.assertNoErrors();
	} finally {
		frontendErrors.dispose();
	}
});

test('KB expense grid prioritizes transaction data and groups row actions', async ({ page }) => {
	await login(page);
	const frontendErrors = watchFrontendErrors(page);

	try {
		await page.goto('expense/kb');

		const grid = page.locator('div[x-data^="datagrid("]').first();
		await expect(grid.getByRole('button', { name: 'Sloupce', exact: true })).toBeVisible();
		await expect(grid.getByRole('columnheader', { name: 'Datum transakce' })).toBeVisible();
		await expect(grid.getByRole('columnheader', { name: 'Hodnota' })).toBeVisible();
		await expect(grid.getByRole('columnheader', { name: 'Hlavní tag' })).toBeVisible();
		await expect(grid.getByRole('columnheader', { name: 'Datum zúčtování' })).toBeHidden();
		await expect(grid.getByRole('columnheader', { name: 'Zdroj' })).toBeHidden();

		await expect(grid.getByRole('link', { name: 'Detail', exact: true }).first()).toBeVisible();
		await expect(grid.getByRole('link', { name: 'Editovat', exact: true }).first()).toBeVisible();
		await grid.getByRole('button', { name: 'Další akce' }).first().click();
		await expect(grid.getByRole('menuitem', { name: 'Duplikovat' }).first()).toBeVisible();

		await page.setViewportSize({ width: 390, height: 844 });
		const mobileGrid = grid.locator('ul.sm\\:hidden[role="list"]');
		await expect(mobileGrid.getByText('Datum transakce', { exact: true }).first()).toBeVisible();
		await expect(mobileGrid.getByText('Hodnota', { exact: true }).first()).toBeVisible();
		await expect(mobileGrid.getByText('Zdroj', { exact: true })).toHaveCount(0);
		await expect(mobileGrid.getByText('Z bankovního účtu', { exact: true })).toHaveCount(0);

		frontendErrors.assertNoErrors();
	} finally {
		frontendErrors.dispose();
	}
});


test('watchlist remembers its page independently of stock asset filters', async ({ page }) => {
	await login(page);
	const frontendErrors = watchFrontendErrors(page);

	try {
		await page.goto('stock-asset-watchlist/');
		await page.getByRole('navigation', { name: 'Stránkování' }).getByRole('link', { name: '2', exact: true }).click();
		await expect(page.getByRole('navigation', { name: 'Stránkování' }).getByRole('link', { name: '2', exact: true })).toHaveAttribute('aria-current', 'page');
		const firstName = await page.locator('tbody tr').first().locator('td').first().innerText();
		await page.getByRole('link', { name: 'Editovat', exact: true }).first().click();
		await expect(page).toHaveURL(/stock-asset-watchlist\/edit/);
		await page.goto('stock-asset-watchlist/');
		await expect(page.locator('tbody tr').first()).toContainText(firstName);
		await expect(page.getByRole('navigation', { name: 'Stránkování' }).getByRole('link', { name: '2', exact: true })).toHaveAttribute('aria-current', 'page');

		await page.goto('stock-asset/');
		await page.getByRole('button', { name: 'Filtry', exact: true }).click();
		await page.locator('input[name$="dg_fi_name"]').fill('No matching asset for grid regression');
		await page.getByRole('button', { name: 'Použít filtry' }).click();
		await expect(page.getByRole('cell', { name: 'Nebyly nalezeny žádné výsledky' })).toBeVisible();
		await page.goto('stock-asset-watchlist/');
		await expect(page.locator('tbody tr').first()).toContainText(firstName);
		await expect(page.getByRole('navigation', { name: 'Stránkování' }).getByRole('link', { name: '2', exact: true })).toHaveAttribute('aria-current', 'page');

		await page.goto('stock-asset/?stockAssetGrid-stateLoaded=1');
		await expect(page.getByRole('link', { name: 'Odebrat filtr Jméno' })).toBeHidden();
		await expect(page.getByRole('link', { name: 'Editovat', exact: true }).first()).toBeVisible();
		await page.goto('stock-asset/');
		await expect(page.getByRole('link', { name: 'Odebrat filtr Jméno' })).toBeHidden();

		frontendErrors.assertNoErrors();
	} finally {
		frontendErrors.dispose();
	}
});
