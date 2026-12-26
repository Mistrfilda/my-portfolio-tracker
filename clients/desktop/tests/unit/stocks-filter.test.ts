import { describe, expect, it } from 'vitest';
import { filterHoldings } from '../../src/renderer/src/features/stocks/filter';
import { yieldHeatmap } from '../../src/renderer/src/features/stocks/yield-heatmap';
import { stocksFixture } from '../fixtures/stocks';

describe('stock portfolio filtering', () => {
	it('matches names without diacritics and ticker case, and combines currency filters', () => {
		const items = stocksFixture().items;
		expect(filterHoldings(items, ' ceska ', 'EUR', 'value-desc')).toEqual([
			items[1],
		]);
		expect(filterHoldings(items, 'exm', '', 'value-desc')).toEqual([items[0]]);
		expect(filterHoldings(items, 'EXM', 'EUR', 'value-desc')).toEqual([]);
	});
	it('sorts by comparable CZK values or broker percentage without changing portfolio shares or input', () => {
		const items = stocksFixture().items;
		const before = structuredClone(items);
		expect(filterHoldings(items, '', '', 'value-desc')).toEqual(items);
		expect(filterHoldings(items, '', '', 'profit-asc')).toEqual([
			items[1],
			items[0],
		]);
		expect(filterHoldings(items, '', '', 'profit-desc')).toEqual(items);
		expect(filterHoldings(items, '', '', 'name-asc')).toEqual([
			items[1],
			items[0],
		]);
		expect(items).toEqual(before);
	});
	it('sorts unavailable yields after actual zero yields', () => {
		const items = stocksFixture().items;
		items[0]!.dividends.yieldOnPricePercent = null;
		items[0]!.dividends.yieldOnCostPercent = null;
		expect(filterHoldings(items, '', '', 'costYield-asc')).toEqual([
			items[1],
			items[0],
		]);
		expect(filterHoldings(items, '', '', 'yield-desc')).toEqual([
			items[1],
			items[0],
		]);
	});
	it('keeps prices and broker profits grouped by currency in both directions', () => {
		const items = stocksFixture().items;
		expect(filterHoldings(items, '', '', 'price-desc')).toEqual([
			items[1],
			items[0],
		]);
		expect(filterHoldings(items, '', '', 'amount-asc')).toEqual(items);
		items[1]!.brokerCurrency = 'CZK';
		expect(filterHoldings(items, '', '', 'amount-asc')).toEqual([
			items[1],
			items[0],
		]);
	});
});

describe('dividend yield heatmap', () => {
	it('ranks both yield columns together across the entire portfolio', () => {
		const item = stocksFixture().items[0]!;
		const level = yieldHeatmap(
			[1, 2, 3, 4, 5].map((value) => ({
				...item,
				dividends: {
					...item.dividends,
					yieldOnPricePercent: value,
					yieldOnCostPercent: value === 5 ? 100 : value + 5,
				},
			})),
		);
		expect([1, 3, 5, 6, 9, 100].map(level)).toEqual([0, 1, 2, 2, 3, 4]);
	});
	it('uses the displayed precision for ties and excludes missing or zero yields', () => {
		const items = stocksFixture().items;
		items[0]!.dividends.yieldOnPricePercent = 4.131;
		items[0]!.dividends.yieldOnCostPercent = 4.134;
		items[1]!.dividends.yieldOnPricePercent = null;
		const level = yieldHeatmap(items);
		expect([4.131, 4.134, 0.004, null].map(level)).toEqual([
			2,
			2,
			undefined,
			undefined,
		]);
	});
});
