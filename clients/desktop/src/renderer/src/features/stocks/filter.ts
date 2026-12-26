import type { StockHolding } from '../../../../shared/stocks';

export const stockColumns = {
	name: 'Společnost',
	exchange: 'Burza',
	price: 'Cena / ks',
	pieces: 'Ks',
	value: 'Hodnota CZK',
	weight: 'Váha',
	yield: 'Z dnešní ceny',
	costYield: 'Z nákupu',
	profit: 'Procenta',
	amount: 'Částka',
};

export type StockColumn = keyof typeof stockColumns;
export type StockSort = `${StockColumn}-${'asc' | 'desc'}`;
export const stockSortOptions: Record<StockSort, string> = {
	'value-desc': 'Nejvyšší hodnota',
	'value-asc': 'Nejnižší hodnota',
	'name-asc': 'Společnost A–Z',
	'name-desc': 'Společnost Z–A',
	'exchange-asc': 'Burza A–Z',
	'exchange-desc': 'Burza Z–A',
	'price-desc': 'Nejvyšší cena za kus',
	'price-asc': 'Nejnižší cena za kus',
	'pieces-desc': 'Nejvíce kusů',
	'pieces-asc': 'Nejméně kusů',
	'weight-desc': 'Nejvyšší váha',
	'weight-asc': 'Nejnižší váha',
	'yield-desc': 'Nejvyšší výnos z ceny',
	'yield-asc': 'Nejnižší výnos z ceny',
	'costYield-desc': 'Nejvyšší výnos z nákupu',
	'costYield-asc': 'Nejnižší výnos z nákupu',
	'profit-desc': 'Nejvyšší zisk v %',
	'profit-asc': 'Nejnižší zisk v %',
	'amount-desc': 'Nejvyšší zisk v měně brokera',
	'amount-asc': 'Nejnižší zisk v měně brokera',
};

export function normalize(value: string): string {
	return value
		.normalize('NFD')
		.replace(/\p{M}/gu, '')
		.toLocaleLowerCase('cs-CZ');
}

const values: Record<
	StockColumn,
	(item: StockHolding) => number | string | null
> = {
	name: (item) => item.stock.name,
	exchange: (item) => item.stock.exchange,
	price: (item) => item.stock.currentPrice,
	pieces: (item) => item.pieces,
	value: (item) => item.currentValueCzk,
	weight: (item) => item.portfolioSharePercent,
	yield: (item) => item.dividends.yieldOnPricePercent,
	costYield: (item) => item.dividends.yieldOnCostPercent,
	profit: (item) => item.brokerAmounts.profitPercent,
	amount: (item) => item.brokerAmounts.profit,
};

export function filterHoldings(
	items: StockHolding[],
	query: string,
	currency: string,
	sort: StockSort,
): StockHolding[] {
	const term = normalize(query.trim());
	const column = sort.split('-')[0] as StockColumn;
	const direction = sort.endsWith('-asc') ? 1 : -1;
	return items
		.filter(
			({ stock }) =>
				(!currency || stock.currency === currency) &&
				normalize(stock.name + ' ' + stock.ticker).includes(term),
		)
		.sort((a, b) => {
			// Compare prices and absolute profits only within the same currency.
			if (column === 'price' && a.stock.currency !== b.stock.currency)
				return a.stock.currency.localeCompare(b.stock.currency);
			if (column === 'amount' && a.brokerCurrency !== b.brokerCurrency)
				return a.brokerCurrency.localeCompare(b.brokerCurrency);
			const left = values[column](a);
			const right = values[column](b);
			if ((left === null) !== (right === null)) return left === null ? 1 : -1;
			const difference =
				typeof left === 'string' && typeof right === 'string'
					? left.localeCompare(right, 'cs-CZ')
					: Number(left) - Number(right);
			return (
				direction * difference ||
				a.stock.name.localeCompare(b.stock.name, 'cs-CZ') ||
				a.stock.id.localeCompare(b.stock.id)
			);
		});
}
