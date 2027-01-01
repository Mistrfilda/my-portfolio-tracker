import { expect, test, type Page } from '@playwright/test';

import { watchFrontendErrors } from './support/consoleErrors';
import { login } from './support/login';

const contentRoute = /\/dashboard\/content(?:[/?]|$)/;

test('active goal cards use equal scales across periods and open their details', async ({ page }) => {
	test.setTimeout(60_000);
	const frontendErrors = watchFrontendErrors(page);
	try {
		await login(page);
		await expect(page.getByRole('region', { name: 'Poslední stažení cen' })).toBeVisible({ timeout: 30_000 });
		const panel = page.getByRole('region', { name: 'Aktuální cíle', exact: true });
		test.skip(await panel.count() === 0, 'This account has no active goals.');
		const cards = panel.getByRole('article');
		const bars = panel.getByRole('progressbar');
		const count = await cards.count();
		expect(count).toBeGreaterThan(0);
		await expect(bars).toHaveCount(count);
		for (const width of [320, 390, 768, 1024, 1440]) {
			await page.setViewportSize({ width, height: 900 });
			const sizes = await cards.evaluateAll(elements => elements.map(card => ({
				width: card.getBoundingClientRect().width,
				overflow: card.scrollWidth > card.clientWidth,
			})));
			const widths = sizes.map(size => size.width);
			expect(Math.max(...widths) - Math.min(...widths)).toBeLessThan(1);
			expect(sizes.some(size => size.overflow)).toBe(false);
			expect(await bars.evaluateAll(elements => elements.every(bar => {
				const value = Number(bar.getAttribute('aria-valuenow'));
				const parts = Array.from(bar.children).slice(0, 4);
				const fill = parts.reduce((sum, part) => sum + (part.firstElementChild?.getBoundingClientRect().width ?? 0), 0);
				const track = parts.reduce((sum, part) => sum + part.getBoundingClientRect().width, 0);
				return track > 0 && Math.abs(fill / track * 100 - value) < 0.1
					&& (bar.lastElementChild as HTMLElement).style.left.endsWith('%');
			}))).toBe(true);
		}
		await panel.getByRole('button', { name: 'Detail cílů' }).click();
		await expect(panel.getByRole('link', { name: 'Vývoj cíle' })).toHaveCount(count);
		await panel.getByRole('button', { name: 'Skrýt detail' }).click();
		await expect(panel.getByRole('link', { name: 'Vývoj cíle' })).toHaveCount(0);
		frontendErrors.assertNoErrors();
	} finally {
		frontendErrors.dispose();
	}
});

test('dashboard aligns update times on phones and desktops', async ({ page }) => {
	test.setTimeout(60_000);
	const frontendErrors = watchFrontendErrors(page);
	try {
		await login(page);
		const updates = page.getByRole('region', { name: 'Poslední stažení cen' });
		await expect(updates).toBeVisible({ timeout: 30_000 });
		await expect(updates.getByText('Akcie', { exact: true })).toBeVisible();
		await expect(updates.getByText('Krypto', { exact: true })).toBeVisible();
		for (const [width, edge] of [[320, 'right'], [390, 'right'], [768, 'top'], [1440, 'top']] as const) {
			await page.setViewportSize({ width, height: 900 });
			const positions = await updates.locator('dd').evaluateAll(
				(elements, edge) => elements.map(element => element.getBoundingClientRect()[edge]),
				edge,
			);
			expect(positions.length).toBeGreaterThanOrEqual(2);
			expect(new Set(positions).size).toBe(1);
			expect(await updates.evaluate(element => element.scrollWidth <= element.clientWidth)).toBe(true);
		}
		frontendErrors.assertNoErrors();
	} finally {
		frontendErrors.dispose();
	}
});

test('dashboard loads data after the mobile menu is ready', async ({ page }) => {
	test.setTimeout(60_000);
	await page.setViewportSize({ width: 390, height: 844 });
	const frontendErrors = watchFrontendErrors(page);
	const releaseContent = await holdDashboardContent(page);

	try {
		await login(page);
		await expect(page.getByRole('status')).toHaveText(/Načítání přehledu portfolia/);
		await expect(page.getByRole('heading', { name: 'Celkové hodnoty portfolia' })).toHaveCount(0);
		await page.getByRole('button', { name: 'Open sidebar' }).click();
		await expect(page.getByRole('navigation', { name: 'Sidebar' }).first()).toBeVisible();
		await page.getByRole('button', { name: 'Close sidebar' }).click();
		await expect(page.getByRole('navigation', { name: 'Sidebar' }).first()).toBeHidden();

		releaseContent();
		await expect(page.getByRole('heading', { name: 'Celkové hodnoty portfolia' })).toBeVisible({ timeout: 30_000 });
		await expect(page.getByText('Poslední stažení cen', { exact: true })).toBeVisible();
		await expect(page.getByRole('heading', { name: 'Výkonnost portfolia', exact: true })).toBeVisible();
		await expect(page.getByRole('status')).toBeHidden();

		// Alpine must initialize the controls inside the asynchronously inserted HTML.
		const monthMap = page.getByRole('button', { name: 'Mapa měsíců' });
		await expect(monthMap).toHaveAttribute('aria-pressed', 'true');
		await page.getByRole('button', { name: 'Roční karty' }).click();
		await expect(page.getByText('Porovnání výkonnosti po jednotlivých letech')).toBeVisible();
		await monthMap.click();
		await expect(monthMap).toHaveAttribute('aria-pressed', 'true');

		const periods = page.getByRole('group', { name: 'Období výkonnosti akcií' });
		await expect(periods.getByRole('button', { name: '1 den' })).toHaveAttribute('aria-pressed', 'true');
		for (const period of ['7 dní', '30 dní', '1 den']) {
			const button = periods.getByRole('button', { name: period, exact: true });
			await button.click();
			await expect(button).toHaveAttribute('aria-pressed', 'true');
			const suffix = period === '1 den' ? 'dne' : `za ${period}`;
			await expect(page.getByText(`Top 4 akcie ${suffix}`, { exact: true })).toBeVisible();
			await expect(page.getByText(`Nejhorší 4 akcie ${suffix}`, { exact: true })).toBeVisible();
		}

		const collapseButton = page.getByRole('button', { name: 'Skrýt', exact: true }).first();
		await expect(collapseButton).toHaveAttribute('aria-expanded', 'true');
		await collapseButton.click();
		await expect(page.getByRole('button', { name: 'Zobrazit', exact: true }).first()).toHaveAttribute('aria-expanded', 'false');
		await expect(page.getByRole('main').getByRole('heading', { level: 1 })).toHaveCount(1);
		frontendErrors.assertNoErrors();
	} finally {
		releaseContent();
		await page.unrouteAll({ behavior: 'wait' });
		frontendErrors.dispose();
	}
});

test('mobile navigation works while dashboard data is still pending', async ({ page }) => {
	await page.setViewportSize({ width: 390, height: 844 });
	const frontendErrors = watchFrontendErrors(page);
	const releaseContent = await holdDashboardContent(page);

	try {
		await login(page);
		await expect(page.getByRole('status')).toBeVisible();
		await page.getByRole('button', { name: 'Open sidebar' }).click();
		await page.getByRole('navigation', { name: 'Sidebar' }).first()
			.getByRole('link', { name: 'Měnový přehled', exact: true }).click();
		await expect(page).toHaveURL(/\/currency-overview\/?$/);
		await expect(page.getByRole('heading', { name: 'Výsledek převodu' })).toBeVisible();
		frontendErrors.assertNoErrors();
	} finally {
		releaseContent();
		await page.unrouteAll({ behavior: 'ignoreErrors' });
		frontendErrors.dispose();
	}
});

test('dashboard can retry a failed background response without reloading the page', async ({ page }) => {
	test.setTimeout(60_000);
	const frontendErrors = watchFrontendErrors(page);
	let contentRequests = 0;
	await page.route(contentRoute, async (route) => {
		contentRequests++;
		if (contentRequests === 1) {
			await route.fulfill({ json: {} });
		} else {
			await route.continue();
		}
	});

	try {
		await login(page);
		const originalDocument = await page.locator('html').elementHandle();
		await expect(page.getByRole('alert')).toHaveText(/Přehled portfolia se nepodařilo načíst/);
		await expect(page.getByRole('status')).toBeHidden();
		await page.getByRole('button', { name: 'Zkusit znovu' }).click();
		await expect(page.getByRole('heading', { name: 'Celkové hodnoty portfolia' })).toBeVisible({ timeout: 30_000 });
		await expect(page.getByRole('alert')).toBeHidden();
		expect(contentRequests).toBe(2);
		expect(await originalDocument!.evaluate((element) => element.isConnected)).toBe(true);
		frontendErrors.assertNoErrors();
	} finally {
		frontendErrors.dispose();
	}
});

test('dashboard background data requires authentication', async ({ request }) => {
	const response = await request.get('dashboard/content', {
		headers: { 'X-Requested-With': 'XMLHttpRequest' },
	});
	const payload = await response.json();

	expect(payload.html).toBeUndefined();
	expect(new URL(payload.redirect).pathname).toMatch(/\/login\/?$/);
});

async function holdDashboardContent(page: Page): Promise<() => void> {
	let releaseContent: () => void = () => {};
	const pending = new Promise<void>((resolve) => {
		releaseContent = resolve;
	});
	await page.route(contentRoute, async (route) => {
		await pending;
		await route.continue();
	});
	return releaseContent;
}
