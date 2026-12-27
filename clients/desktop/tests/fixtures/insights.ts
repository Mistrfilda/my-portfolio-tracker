import type {
	AnnouncementPage,
	DividendScenarios,
	ForecastDetail,
	ForecastTotals,
	Fundamentals,
} from '../../src/shared/insights';
import type { OrderOptions, PurchaseInput } from '../../src/shared/portfolio';

export const first = 'ab165c89-d470-4bf8-a614-4e963ce7960e';
export const second = '5e4155bf-3b9c-4698-bd46-6e69498759eb';
const stock = { id: first, ticker: 'EXM', name: 'Example Technology' };
const other = { id: second, ticker: 'ENE', name: 'Česká energie' };
const generatedAt = '2026-10-25T12:00:00+01:00';

export const announcements: AnnouncementPage = {
	generatedAt,
	page: 1,
	hasMore: true,
	items: [
		{
			id: first,
			stock,
			exDate: '2026-12-01',
			paymentDate: null,
			declarationDate: '2026-10-01',
			type: 'special',
			currency: 'USD',
			grossAmountPerShare: 1,
			netAmountPerShare: 0.85,
			taxPercent: 15,
		},
	],
};
export const scenarios: DividendScenarios = {
	generatedAt,
	items: [
		{
			id: first,
			year: 2026,
			trend: 'Neutrální',
			trendCode: 'neutral',
			isDefault: true,
			state: 'finished',
			calculatedAt: generatedAt,
		},
		{
			id: second,
			year: 2026,
			trend: 'Optimistický',
			trendCode: 'optimistic_15',
			isDefault: false,
			state: 'finished',
			calculatedAt: generatedAt,
		},
	],
};
const totals: ForecastTotals = {
	currency: 'CZK',
	received: { net: 850, gross: 1000 },
	remaining: { net: 1700, gross: 2000 },
	annual: { net: 2550, gross: 3000 },
};
export const detail: ForecastDetail = {
	generatedAt,
	scenario: scenarios.items[0]!,
	totalCzk: totals,
	byCurrency: [totals],
	months: Array.from({ length: 12 }, (_, i) => {
		const confirmed = i === 2;
		const amount = confirmed ? totals.received : totals.remaining;
		const active = confirmed || i === 10;
		return {
			month: i + 1,
			totalCzk: active ? amount : { net: 0, gross: 0 },
			items: active
				? [{ stock: other, currency: 'CZK', confirmed, amount }]
				: [],
		};
	}),
	records: [
		{
			recordId: '4bf83db6-9f4f-4f4e-9972-b3bbc79b3a68',
			stock: other,
			pieces: 100,
			usualMonths: [3, 11],
			receivedMonths: [3],
			receivedPerShare: { net: 8.5, gross: 10 },
			remainingPerShare: { net: 17, gross: 20 },
			annualPerShare: { net: 25.5, gross: 30 },
			customNet: null,
			customGross: null,
			special: 1.75,
			specialGross: 2,
			totals,
		},
	],
};
export const fundamentals: Fundamentals = {
	generatedAt,
	columns: [
		{
			key: 'cap',
			label: 'Tržní kapitalizace',
			group: 'Valuační násobky',
			kind: 'amount',
		},
		{ key: 'pe', label: 'P/E', group: 'Valuační násobky', kind: 'float' },
		{
			key: 'roe',
			label: 'Rentabilita kapitálu',
			group: 'Hospodaření',
			kind: 'percentage',
		},
	],
	companies: [
		{
			stock,
			importedAt: generatedAt,
			values: [
				{
					key: 'cap',
					number: 1000,
					currency: 'USD',
					amountCzk: 23000,
					text: null,
				},
				{
					key: 'pe',
					number: 12.34,
					currency: null,
					amountCzk: null,
					text: '12.34',
				},
				{
					key: 'roe',
					number: 8.25,
					currency: null,
					amountCzk: null,
					text: null,
				},
			],
		},
		{
			stock: other,
			importedAt: generatedAt,
			values: [
				{
					key: 'cap',
					number: 14000,
					currency: 'CZK',
					amountCzk: 14000,
					text: null,
				},
			],
		},
	],
};
export const options: OrderOptions = {
	generatedAt,
	stocks: [
		{ stock, exchange: 'NASDAQ', currency: 'USD' },
		{ stock: other, exchange: 'Praha', currency: 'CZK' },
	],
	accounts: [
		{ id: second, label: 'Testovací účet', currency: 'CZK', isDefault: true },
	],
};
export const purchase: PurchaseInput = {
	stockId: first,
	accountId: second,
	date: '2026-10-02',
	pieces: 4,
	currency: 'USD',
	pricePerPiece: 12.25,
	brokerTotal: { amount: 1040, currency: 'CZK' },
};
