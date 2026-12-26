import { expect, test } from '@playwright/test';
import colors from 'tailwindcss/colors';

import { watchFrontendErrors } from './support/consoleErrors';
import { login } from './support/login';

test('dashboard cards show Portu on light green and currency icons in their assigned colors', async ({ page }) => {
	test.setTimeout(60_000);
	const frontendErrors = watchFrontendErrors(page);

	try {
		await login(page);
		const cards = page.getByRole('main').locator('dl > div:has(dt)');
		const portuBackground = await page.evaluate(color => {
			const reference = document.createElement('span');
			reference.style.backgroundColor = color;
			document.body.append(reference);
			const background = getComputedStyle(reference).backgroundColor;
			reference.remove();
			return background;
		}, colors.green[50]);
		for (const label of ['Aktuální zainvestováno v portu', 'Aktuální hodnota portfolia v portu']) {
			const card = cards.filter({ has: page.getByText(label, { exact: true }) });
			await expect(card).toBeVisible({ timeout: 30_000 });
			await expect(card.locator('div:has(> svg)')).toHaveCSS('background-color', portuBackground);
		}
		const transparent = await cards.locator('div:has(> svg)').evaluateAll((icons) => icons
			.filter((icon) => getComputedStyle(icon).backgroundColor === 'rgba(0, 0, 0, 0)')
			.map((icon) => icon.className));
		expect([...new Set(transparent)]).toEqual([]);

		await page.getByText('Další měnové páry').click();
		for (const pair of ['EUR - CZK', 'PLN - CZK']) {
			const icon = page.getByText(pair, { exact: true }).locator('svg');
			await expect(icon).toBeVisible();
			const color = await icon.evaluate(element => getComputedStyle(element).color);
			expect(color).not.toBe('rgb(255, 255, 255)');
			await expect(icon.locator('path').first()).toHaveCSS('fill', color);
		}
		frontendErrors.assertNoErrors();
	} finally {
		frontendErrors.dispose();
	}
});

test('valuation badges use colored rings in the model table', async ({ page }) => {
	await login(page);
	const frontendErrors = watchFrontendErrors(page);

	try {
		await page.goto('stock-valuation-model/');
		await expect(page.getByRole('heading', { name: 'Valuační modely' })).toBeVisible();
		await page.getByText('Pokročilá matice modelů', { exact: true }).click();
		const badges = page.getByRole('table').locator('tbody td[title] span:visible');
		await expect(badges.first()).toBeVisible();
		const unstyled = await badges.evaluateAll((elements) => elements
			.filter((badge) => !getComputedStyle(badge).getPropertyValue('--tw-ring-color'))
			.map((badge) => badge.className));
		expect([...new Set(unstyled)]).toEqual([]);
		frontendErrors.assertNoErrors();
	} finally {
		frontendErrors.dispose();
	}
});

test('compiled CSS covers PHP badge and valuation colors even for states absent from local data', async ({ page }) => {
	const frontendErrors = watchFrontendErrors(page);

	try {
		await page.goto('login/');
		// Build class names at runtime so Tailwind cannot discover them in this test.
		const missing = await page.evaluate((palette) => {
			const probe = document.createElement('span');
			const reference = document.createElement('span');
			document.body.append(probe, reference);
			const missing: string[] = [];

			function checkColor(utility: string, property: 'backgroundColor' | 'color' | 'borderTopColor' | 'boxShadow', color: string) {
				probe.className = property === 'boxShadow' ? `ring-1 ring-inset ${utility}` : utility;
				reference.style.color = color;
				const expected = getComputedStyle(reference).color;
				const actual = getComputedStyle(probe)[property];
				if (property === 'boxShadow' ? !actual.includes(expected) : actual !== expected) {
					missing.push(utility);
				}
			}

			// ColumnBadge and ColumnBadgeArray.
			for (const color of ['blue', 'cyan', 'emerald', 'gray', 'green', 'indigo', 'red', 'teal', 'yellow'] as const) {
				checkColor(`bg-${color}-100`, 'backgroundColor', palette[color][100]);
				checkColor(`text-${color}-600`, 'color', palette[color][600]);
			}

			const modelColors = ['green', 'blue', 'red', 'yellow', 'gray'] as const; // StockValuationModelState
			const industryColors = ['gray', 'orange', 'green', 'red'] as const; // StockIndustryComparisonMetric
			for (const color of new Set([...modelColors, ...industryColors])) {
				checkColor(`bg-${color}-50`, 'backgroundColor', palette[color][50]);
				checkColor(`text-${color}-700`, 'color', palette[color][700]);
			}
			for (const color of modelColors) {
				checkColor(`ring-${color}-700/10`, 'boxShadow', `color-mix(in oklab, ${palette[color][700]} 10%, transparent)`);
			}
			for (const color of industryColors) {
				checkColor(`border-${color}-200`, 'borderTopColor', palette[color][200]);
				checkColor(`text-${color}-600`, 'color', palette[color][600]);
				checkColor(`ring-${color}-600/20`, 'boxShadow', `color-mix(in oklab, ${palette[color][600]} 20%, transparent)`);
			}
			probe.remove();
			reference.remove();
			return missing;
		}, colors);
		expect(missing).toEqual([]);
		frontendErrors.assertNoErrors();
	} finally {
		frontendErrors.dispose();
	}
});
