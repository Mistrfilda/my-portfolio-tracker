import { PuppeteerScraperBase } from './PuppeteerScraperBase.js';

export class CryptoScapper extends PuppeteerScraperBase {
	async processEntry(page, entry, index) {
		const { id, name, currency } = entry;

		const selectors = [
			'main table:has([data-testid-cell="full_day_price"])',
			'main table:has([data-field="regularMarketPrice"])',
		];

		let element = null;
		let usedSelector = null;

		// Pokus o najití elementu s různými selektory
		for (const selector of selectors) {
			try {
				console.log(`Trying selector for ${name}: ${selector}`);
				element = await page.waitForSelector(selector, { timeout: 5000 });
				usedSelector = selector;
				console.log(`Success with selector: ${selector}`);
				break;
			} catch (selectorError) {
				console.log(`Selector failed for ${name}: ${selector} - ${selectorError.message}`);
				continue;
			}
		}

		// Pokud se nepodařilo najít element žádným selektorem
		if (!element) {
			console.error(`Failed to find crypto table for ${name} with any selector`);
			return null;
		}

		try {
			const textContent = await page.evaluate(el => el.textContent, element);
			const html = await page.evaluate(el => el.innerHTML, element);

			console.log(`Text content for ${name} (using ${usedSelector}):`, textContent);

			return {
				id,
				name,
				currency,
				textContent,
				html,
				usedSelector // Pro debug účely
			};
		} catch (error) {
			console.error(`Failed to extract content from element for ${name}:`, error);
			return null;
		}
	}
}
