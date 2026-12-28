import { expect, test, type Page } from '@playwright/test';

import { watchFrontendErrors } from './support/consoleErrors';
import { login } from './support/login';

test('monthly income dashboard keeps the primary progress and detailed scenarios accessible', async ({ page }) => {
	await login(page);
	const frontendErrors = watchFrontendErrors(page);

	try {
		await page.goto('work-monthly-income/');

		await expect(page.getByRole('heading', { name: 'Aktuální měsíc' })).toBeVisible();
		await expect(page.getByText('Vyděláno', { exact: true })).toBeVisible();
		await expect(page.getByText('Odpracováno', { exact: true })).toBeVisible();
		await expect(page.getByText('Hodinová sazba', { exact: true })).toBeVisible();
		await expect(page.getByRole('heading', { name: 'Nejbližší cíle' })).toBeVisible();
		await expect(page.getByRole('heading', { name: /Přehled za rok/ })).toBeVisible();

		const goalsDetails = page.locator('details').filter({ hasText: 'Kompletní plán cílů' });
		const incomeDetails = page.locator('details').filter({ hasText: 'Kalkulačka příjmu' });
		await expect(goalsDetails).not.toHaveAttribute('open');
		await expect(incomeDetails).not.toHaveAttribute('open');
		await page.getByText('Kompletní plán cílů', { exact: true }).click();
		await expect(goalsDetails).toHaveAttribute('open');
		await expect(goalsDetails.getByRole('columnheader', { name: 'Ø / kalendářní den' })).toBeVisible();
		await expect(goalsDetails.getByRole('columnheader', { name: 'Ø / pracovní den' })).toBeVisible();

		await page.setViewportSize({ width: 390, height: 844 });
		await expectNoHorizontalPageOverflow(page);
		await expect(page.getByText('Vyděláno', { exact: true })).toBeVisible();

		frontendErrors.assertNoErrors();
	} finally {
		frontendErrors.dispose();
	}
});

test('a purchase row previews and selects its own price marker', async ({ page }) => {
	await login(page);
	const frontendErrors = watchFrontendErrors(page);
	try {
		await page.goto('stock-asset-position-detail/');
		const position = page.getByRole('article').filter({ has: page.getByRole('table', { name: /^Nákupy / }) }).first();
		const row = position.getByRole('row').filter({ has: page.getByRole('cell') }).first();
		const marker = position.getByRole('button', { name: /^Nákup za / }).first();
		const tooltip = position.getByRole('tooltip');
		const id = await marker.getAttribute('aria-describedby');
		await row.hover();
		await expect(tooltip).toHaveAttribute('id', id!);
		await position.getByRole('heading', { name: 'Cena za akcii' }).hover();
		await expect(tooltip).toBeHidden();

		await row.click();
		await position.getByRole('heading', { name: 'Cena za akcii' }).hover();
		await expect(row).toHaveAttribute('aria-selected', 'true');
		await expect(tooltip).toHaveAttribute('id', id!);
		await page.keyboard.press('Escape');
		await expect(tooltip).toBeHidden();
		frontendErrors.assertNoErrors();
	} finally {
		frontendErrors.dispose();
	}
});

test('currency overview converts an amount and switches the responsive quick table', async ({ page }) => {
	await login(page);
	const frontendErrors = watchFrontendErrors(page);

	try {
		await page.goto('currency-overview/');

		const amountInput = page.getByLabel('Částka');
		const sourceCurrency = page.getByLabel('Zdrojová měna');
		await expect(amountInput).toHaveValue('1000');
		await expect(sourceCurrency).toHaveValue('CZK');
		await expect(page.getByRole('heading', { name: 'Výsledek převodu' })).toBeVisible();

		await amountInput.fill('');
		await expect(page.getByRole('button', { name: 'Převést' })).toBeDisabled();
		await amountInput.fill('2500');
		await sourceCurrency.fill('EUR');
		await page.getByRole('option', { name: 'EUR', exact: true }).click();
		await page.getByRole('button', { name: 'Převést' }).click();
		await expect(page.getByLabel('Částka')).toHaveValue('2500');
		await expect(page.getByLabel('Zdrojová měna')).toHaveValue('EUR');

		const gbpTab = page.getByRole('tab', { name: 'GBP' });
		await gbpTab.click();
		await expect(gbpTab).toHaveAttribute('aria-selected', 'true');
		await expect(page.getByRole('tabpanel', { name: 'GBP' })).toBeVisible();

		await page.setViewportSize({ width: 390, height: 844 });
		await expectNoHorizontalPageOverflow(page);
		await expect(page.getByRole('button', { name: 'Převést' })).toBeVisible();

		frontendErrors.assertNoErrors();
	} finally {
		frontendErrors.dispose();
	}
});

test('performance map and year selector stay in sync in both directions', async ({ page }) => {
	await login(page);
	const frontendErrors = watchFrontendErrors(page);
	try {
		await page.goto('portfolio-statistic-total/');
		const year = page.getByRole('combobox', { name: 'Vybraný rok' });
		await expect(year).toHaveValue(/^\d{4}$/);
		const initialYear = await year.inputValue();
		await year.click();
		const other = page.getByRole('option').filter({ hasNotText: initialYear }).first();
		const otherYear = (await other.innerText()).trim();
		await other.click();
		await expect(year).toHaveValue(otherYear);
		await expect(page.getByRole('button', { name: new RegExp(`${otherYear} · `), pressed: true })).toBeVisible();

		await page.getByRole('button', { name: initialYear, exact: true }).click();
		await expect(year).toHaveValue(initialYear);
		frontendErrors.assertNoErrors();
	} finally {
		frontendErrors.dispose();
	}
});

test('financial independence overview exposes tracker defaults and editable assumptions', async ({ page }) => {
	await login(page);
	const frontendErrors = watchFrontendErrors(page);

	try {
		await page.goto('financial-independence/');

		await expect(page.getByRole('heading', { name: 'Finanční nezávislost' })).toBeVisible();
		await expect(page.getByRole('heading', { name: 'Výchozí data z trackeru' })).toBeVisible();
		await expect(page.getByRole('heading', { name: 'Kalkulačka scénáře' })).toBeVisible();
		await expect(page.getByRole('heading', { name: 'Výsledek modelu' })).toBeVisible();
		await expect(page.getByRole('heading', { name: 'Srovnání míry výběru' })).toBeVisible();
		await expect(page.getByRole('heading', { name: 'Historický výnos použitý v kalkulačce' })).toBeVisible();
		await expect(page.getByLabel('Cílové měsíční náklady')).toBeVisible();
		await expect(page.getByLabel('Očekávaný celkový roční výnos')).toBeVisible();
		await expect(page.getByLabel('Roční míra výběru')).toBeVisible();
		await expect(page.getByLabel('Rok narození')).toBeVisible();
		await expect(page.getByLabel('Rok narození')).toHaveValue('1996');
		await expect(page.getByLabel('Modelovaný věk dožití')).toBeVisible();
		await expect(page.getByLabel('Modelovaný věk dožití')).toHaveValue('80');
		await expect(page.getByText('Přibližný věk při dosažení', { exact: true })).toBeVisible();
		await expect(page.getByRole('link', { name: 'Obnovit data z trackeru' })).toBeVisible();
		expect(await page.locator('form').evaluate((form) => (form as HTMLFormElement).checkValidity())).toBe(true);

		await page.getByLabel('Roční míra výběru').fill('4');
		await page.getByRole('button', { name: 'Přepočítat scénář' }).click();
		await expect.poll(() => new URL(page.url()).searchParams.get('withdrawalRatePercentage')).toBe('4');
		await expect.poll(() => new URL(page.url()).searchParams.get('birthYear')).toBe('1996');
		await expect.poll(() => new URL(page.url()).searchParams.get('plannedLifespanAge')).toBe('80');
		await expect(page.getByLabel('Roční míra výběru')).toHaveValue('4');

		await page.setViewportSize({ width: 390, height: 844 });
		await expectNoHorizontalPageOverflow(page);
		await expect(page.getByRole('heading', { name: 'Výsledek modelu' })).toBeVisible();

		frontendErrors.assertNoErrors();
	} finally {
		frontendErrors.dispose();
	}
});

async function expectNoHorizontalPageOverflow(page: Page): Promise<void> {
	await expect.poll(async () => await page.evaluate(() => {
		return document.documentElement.scrollWidth - document.documentElement.clientWidth;
	})).toBeLessThanOrEqual(1);
}
