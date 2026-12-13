import { expect, test } from '@playwright/test';

import { watchFrontendErrors } from './support/consoleErrors';
import { login } from './support/login';

test('portfolio charts load and draw line, doughnut and bar series', async ({ page }) => {
	await login(page);
	const frontendErrors = watchFrontendErrors(page);

	try {
		const chartIds = ['portfolioTotalValueLastMonthChart', 'totalInvestedAmountPieChart', 'stockDividendsByMonthChart'];
		const [responses] = await Promise.all([
			Promise.all(chartIds.map((id) => page.waitForResponse((response) =>
				new URL(response.url()).searchParams.get('do') === `${id}-getChartData`,
			))),
			page.goto('portfolio-statistic-chart/'),
		]);

		for (const [index, response] of responses.entries()) {
			const id = chartIds[index];
			expect(response.ok(), id).toBe(true);
			expect(await response.json()).toMatchObject({
				labels: expect.any(Array),
				datasets: expect.arrayContaining([expect.objectContaining({ data: expect.any(Array) })]),
			});

			const chart = page.locator(`section#${id}`);
			const canvas = chart.locator('canvas');
			await expect(canvas).toBeVisible();
			await expect(chart.getByRole('status')).toBeHidden();
			await expect.poll(() => canvas.evaluate((element: HTMLCanvasElement) => {
				const context = element.getContext('2d');
				if (!context || !element.width || !element.height) return false;
				const pixels = context.getImageData(0, 0, element.width, element.height).data;
				return pixels.some((value, i) => i % 4 === 3 && value > 0);
			}), { message: `${id} should paint pixels on the canvas` }).toBe(true);
		}

		const controls = page.getByRole('group', { name: 'Zobrazení hodnot grafu' });
		const change = controls.getByRole('button', { name: 'Změna' });
		const totals = controls.getByRole('button', { name: 'Celkové hodnoty' });
		await expect(change).toHaveAttribute('aria-pressed', 'true');
		await totals.click();
		await expect(totals).toHaveAttribute('aria-pressed', 'true');
		await expect(page.getByText('Absolutní hodnota v jednotlivých dnech')).toBeVisible();
		await change.click();
		await expect(change).toHaveAttribute('aria-pressed', 'true');
		await expect(totals).toHaveAttribute('aria-pressed', 'false');
		await page.locator('#portfolioTotalValueLastMonthChart')
			.getByRole('button', { name: 'Obnovit původní měřítko grafu' }).click();
		frontendErrors.assertNoErrors();
	} finally {
		frontendErrors.dispose();
	}
});
