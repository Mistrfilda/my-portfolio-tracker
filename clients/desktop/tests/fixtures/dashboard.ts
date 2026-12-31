import type {
	CompanyDividend,
	DashboardHistory,
	DashboardSnapshot,
	DashboardSummary,
	ExchangeRate,
	PortfolioGoal,
} from '../../src/shared/dashboard';

// Synthetic data only; never copied from a user's portfolio.
export const summary: DashboardSummary = {
	generatedAt: '2026-10-25T12:00:00+01:00',
	currency: 'CZK',
	total: {
		investedAmount: 1_000_000,
		currentValue: 1_212_500,
		profit: 212_500,
		profitPercent: 21.25,
	},
	stocks: {
		amounts: {
			investedAmount: 820_000,
			currentValue: 1_000_000,
			profit: 180_000,
			profitPercent: 21.95,
		},
		closedPositionsProfitIncludingDividends: 18_250,
		byTradingCurrency: [
			{ currency: 'USD', currentValue: 700_000 },
			{ currency: 'EUR', currentValue: 300_000 },
		],
	},
	crypto: {
		investedAmount: 130_000,
		currentValue: 150_000,
		profit: 20_000,
		profitPercent: 15.38,
	},
	portu: {
		investedAmount: 50_000,
		currentValue: 62_500,
		profit: 12_500,
		profitPercent: 25,
	},
	dividends: {
		byYear: [
			{ year: 2026, grossAmount: 29_500, netAmount: 25_075 },
			{ year: 2025, grossAmount: 21_000, netAmount: 17_850 },
		],
		remainingForecast: { year: 2026, grossAmount: 5_000, netAmount: 4_250 },
	},
	performance: {
		from: '2024-01-01',
		to: '2026-10-24',
		timeWeightedReturnPercent: 18.42,
		annualizedTimeWeightedReturnPercent: 6.34,
		moneyWeightedReturnPercent: 20.15,
		xirrPercent: null,
	},
	priceDownloads: {
		stocks: { latest: '2026-10-24T11:00:00+02:00', oldest: null, missing: 1 },
		crypto: { latest: null, oldest: null, missing: 0 },
		portu: '2026-10-23',
	},
	weeklyMovers: {
		best: [
			{
				stock: { id: 'stock-tech', name: 'Example Technology', ticker: 'EXM' },
				changePercent: 7.7,
			},
		],
		worst: [],
	},
	monthlyMovers: {
		best: [
			{
				stock: { id: 'stock-tech', name: 'Example Technology', ticker: 'EXM' },
				changePercent: 12.3,
			},
		],
		worst: [],
	},
	stockMovers: {
		best: [
			{
				stock: { id: 'stock-tech', name: 'Example Technology', ticker: 'EXM' },
				changePercent: 2.48,
			},
			{
				stock: { id: 'stock-b', name: 'Example Energy', ticker: 'ENE' },
				changePercent: 0.76,
			},
		],
		worst: [
			{
				stock: { id: 'stock-c', name: 'Example Industries', ticker: 'IND' },
				changePercent: -1.32,
			},
		],
	},
};

export const dividendResponse = {
	items: [
		{
			id: 'record-a',
			dividend: {
				stock: { id: 'stock-tech', name: 'Example Technology', ticker: 'EXM' },
				exDate: '2026-10-20',
				paymentDate: '2026-11-03',
			},
			currency: 'USD',
			grossAmount: 125,
			netAmount: 106.25,
			reinvested: false,
		},
	],
};

export const goals: PortfolioGoal[] = [
	{
		id: 'goal-invested',
		type: 'total_invested_amount',
		currency: 'CZK',
		startDate: '2026-01-01',
		endDate: '2026-12-31',
		name: null,
		unit: 'currency',
		pace: null,
		repeatable: null,
		valueAtStart: 1_000_000,
		currentValue: 1_212_500,
		targetValue: 1_500_000,
		completionPercent: 42.5,
		remainingAmount: 287_500,
		updatedAt: '2026-10-25T12:00:00+01:00',
	},
	{
		id: 'goal-dividends',
		type: 'total_dividend_amount',
		currency: 'CZK',
		startDate: '2026-01-01',
		endDate: '2026-12-31',
		name: null,
		unit: 'currency',
		pace: null,
		repeatable: null,
		valueAtStart: 0,
		currentValue: 25_075,
		targetValue: 20_000,
		completionPercent: 125.375,
		remainingAmount: -5_075,
		updatedAt: '2026-10-25T12:00:00+01:00',
	},
	{
		id: 'goal-monthly-income',
		type: 'monthly_income',
		currency: 'CZK',
		startDate: '2026-10-01',
		endDate: '2026-10-31',
		name: null,
		unit: 'currency',
		pace: null,
		repeatable: 'monthly',
		valueAtStart: 0,
		currentValue: 65_000,
		targetValue: 100_000,
		completionPercent: 65,
		remainingAmount: 35_000,
		updatedAt: '2026-10-25T12:00:00+01:00',
	},
];

export const rates: ExchangeRate[] = [
	['USD', 'CZK', 23.1],
	['EUR', 'CZK', 24.6],
	['GBP', 'CZK', 29.2],
	['PLN', 'CZK', 5.8],
	['NOK', 'CZK', 2.1],
	['USD', 'EUR', 0.94],
	['EUR', 'USD', 1.06],
	['CZK', 'USD', 0.0433],
	['CZK', 'EUR', 0.0406],
	['CZK', 'GBP', 0.0342],
	['GBP', 'EUR', 1.18],
	['GBP', 'USD', 1.26],
].map(([fromCurrency, toCurrency, rate]) => ({
	fromCurrency: fromCurrency as ExchangeRate['fromCurrency'],
	toCurrency: toCurrency as ExchangeRate['toCurrency'],
	rate: rate as number,
	forDate: '2026-10-23',
	updatedAt: '2026-10-23T15:00:00Z',
	source: 'CNB',
}));

export const lastYear: CompanyDividend[] = [
	{
		id: 'previous-event',
		stock: { id: 'stock-b', name: 'Example Energy', ticker: 'ENE' },
		exDate: '2025-10-12',
		paymentDate: null,
		currency: 'EUR',
		grossAmountPerShare: 1.5,
		netAmountPerShare: 1.275,
	},
];

const balances = [
	975, 991, 1020, 1005, 1070, 1050, 1095, 1075, 1130, 1170, 1150, 1195, 1212.5,
].map((value, index) => ({
	date: new Date(Date.UTC(2025, 10 + index, index === 12 ? -7 : 0))
		.toISOString()
		.slice(0, 10),
	currentValue: value * 1000,
	investedAmount: 880_000 + index * 10_000,
}));

export const history: DashboardHistory = {
	yearReturnPercent: 9.18,
	monthReturnPercent: 0.62,
	ranges: [
		{
			label: '1T',
			timeWeightedReturnPercent: null,
			points: [
				{
					date: '2026-10-17',
					currentValue: 1_201_000,
					investedAmount: 1_000_000,
				},
				{
					date: '2026-10-20',
					currentValue: 1_196_000,
					investedAmount: 1_000_000,
				},
				{
					date: '2026-10-24',
					currentValue: 1_212_500,
					investedAmount: 1_000_000,
				},
			],
		},
		{ label: '6M', timeWeightedReturnPercent: 5.8, points: balances.slice(-7) },
		{ label: '1R', timeWeightedReturnPercent: 11.42, points: balances },
		{
			label: 'Vše',
			timeWeightedReturnPercent: 18.42,
			points: [
				{ date: '2024-01-01', currentValue: 710_000, investedAmount: 700_000 },
				...balances,
			],
		},
	],
	periods: [
		{
			year: 2026,
			month: null,
			currentValue: 1_212_500,
			investedAmount: 1_000_000,
			profitIncludingIncome: 117_575,
			realizedProfit: 0,
			netDividends: 25_075,
			timeWeightedReturnPercent: 9.18,
		},
		...[0.62, 3.2, -2.35, 2.8, 4.1, -2.7, 3.45, -2.75, 4.3, -2.4].map(
			(twr, i) => ({
				year: 2026,
				month: 10 - i,
				currentValue: balances[12 - i]!.currentValue,
				investedAmount: balances[12 - i]!.investedAmount,
				profitIncludingIncome:
					balances[12 - i]!.currentValue -
					balances[11 - i]!.currentValue -
					10_000 +
					(i === 0 ? 2575 : 2500),
				realizedProfit: 0,
				netDividends: i === 0 ? 2575 : 2500,
				timeWeightedReturnPercent: twr,
			}),
		),
		{
			year: 2025,
			month: null,
			currentValue: 1_020_000,
			investedAmount: 900_000,
			profitIncludingIncome: 92_850,
			realizedProfit: 5000,
			netDividends: 17_850,
			timeWeightedReturnPercent: 8.1,
		},
		{
			year: 2025,
			month: 12,
			currentValue: 1_020_000,
			investedAmount: 900_000,
			profitIncludingIncome: 21_000,
			realizedProfit: 0,
			netDividends: 2_000,
			timeWeightedReturnPercent: 2.1,
		},
	],
};

export function dashboardFixture(): DashboardSnapshot {
	return structuredClone({
		summary: { data: summary, issue: null },
		history: { data: history, issue: null },
		lastYear: { data: lastYear, issue: null },
		dividends: {
			data: [
				{
					id: 'record-a',
					stock: dividendResponse.items[0]!.dividend.stock,
					exDate: '2026-10-20',
					paymentDate: '2026-11-03',
					currency: 'USD',
					grossAmount: 125,
					netAmount: 106.25,
					reinvested: false,
				},
			],
			issue: null,
		},
		rates: { data: rates, issue: null },
		goals: { data: goals, issue: null },
	});
}
