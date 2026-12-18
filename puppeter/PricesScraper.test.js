import assert from 'node:assert/strict';
import test from 'node:test';
import { PricesScraper } from './PricesScraper.js';

const entry = { id: 'test', name: 'Test stock', currency: 'GBP' };
const selector = '[data-testid="qsp-price"]';

async function scrapePrice(textContent, animatedPrice = null) {
	const element = {
		textContent,
		querySelector: query => query === 'number-flow-svelte > span' && animatedPrice !== null
			? { textContent: animatedPrice }
			: null,
	};
	const page = {
		waitForSelector: async query => query === selector ? element : null,
		evaluate: async (extract, node) => extract(node),
	};

	return new PricesScraper().processEntry(page, entry);
}

test('reads the animated quote without CSS digits or a second pence conversion', async () => {
	const css = ':where(number-flow-svelte){line-height:1}number-flow-svelte > span{padding:'
		+ 'calc(round(nearest, calc(var(--number-flow-mask-height, 0.25em) / 2), 1px) * 2) 0}';
	assert.deepEqual(await scrapePrice(css + '5,940.00', '5,940.00'), {
		...entry, price: '5940.00', usedSelector: selector,
	});
});

test('keeps plain quotes as decimal strings', async () => {
	assert.equal((await scrapePrice(' 242.60 ')).price, '242.60');
	assert.equal((await scrapePrice('1.234')).price, '1.234');
});

test('rejects ambiguous, missing and non-positive prices', async () => {
	for (const text of ['line-height:1;0.25em 36.50', '36.50 +1.25%', '36,50', '--', '', '-1', '0', '9'.repeat(400)]) {
		assert.equal(await scrapePrice(text), null);
	}
});
