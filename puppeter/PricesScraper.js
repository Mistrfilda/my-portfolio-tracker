import { PuppeteerScraperBase } from './PuppeteerScraperBase.js';

export class PricesScraper extends PuppeteerScraperBase {
	async processEntry(page, entry) {
		const { id, name, currency } = entry;
		const usedSelector = '[data-testid="qsp-price"]';

		try {
			const element = await page.waitForSelector(usedSelector, { timeout: 5000 });
			const quote = await page.evaluate(el => {
				// The animated quote includes a style element with digits alongside the price.
				const value = el.querySelector('number-flow-svelte > span') ?? el;
				return value.textContent.trim();
			}, element);

			const price = quote.replaceAll(',', '');
			const amount = Number(price);
			if (!/^(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d+)?$/.test(quote) || !Number.isFinite(amount) || amount <= 0) {
				console.error(`Invalid stock price for ${name}`);
				return null;
			}

			console.log(`Price for ${name}: ${price}`);
			return { id, name, currency, price, usedSelector };
		} catch (error) {
			console.error(`Failed to extract price for ${name}: ${error.message}`);
			return null;
		}
	}
}
