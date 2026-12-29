import type {
	CryptoPortfolio,
	ClosedCryptoPortfolio,
	GoalOverview,
	GoalProgress,
	PortuPortfolio,
} from '../../src/shared/assets';
import type { ExchangeRatesMode } from '../../src/shared/reports';
import { summary } from './dashboard';

const generatedAt = summary.generatedAt;
const base = { generatedAt, currency: 'CZK' } as const;

function amounts(investedAmount: number, currentValue: number) {
	const profit = currentValue - investedAmount;
	return {
		investedAmount,
		currentValue,
		profit,
		profitPercent: (profit / investedAmount) * 100,
	};
}

function purchase(
	id: string,
	orderDate: string,
	pieces: number,
	purchasePrice: number,
) {
	return {
		id,
		orderDate,
		pieces,
		purchasePrice,
		brokerCost: { amount: pieces * purchasePrice, currency: 'USD' as const },
	};
}

function prices(price: number) {
	return Array.from({ length: 60 }, (_, i) => ({
		date: new Date(Date.UTC(2026, 0, 3 + i * 5)).toISOString().slice(0, 10),
		price:
			i === 59
				? price
				: price *
					(0.78 + i / 270 + 0.07 * Math.sin(i / 4) + 0.02 * Math.cos(i * 3)),
	}));
}

export function cryptoFixture(): CryptoPortfolio {
	return {
		...base,
		total: summary.crypto,
		items: [
			{
				asset: { id: 'btc', name: 'Bitcoin', ticker: 'BTC', currency: 'USD' },
				pieces: 0.04,
				price: 90000,
				pricedAt: generatedAt,
				amounts: amounts(2800, 3600),
				currentValueCzk: 90000,
				positions: [
					purchase('btc2', '2026-05-04', 0.02, 75000),
					purchase('btc1', '2026-03-05', 0.02, 65000),
				],
				history: prices(90000),
			},
			{
				asset: { id: 'eth', name: 'Ethereum', ticker: 'ETH', currency: 'USD' },
				pieces: 1,
				price: 2000,
				pricedAt: generatedAt,
				amounts: amounts(2200, 2000),
				currentValueCzk: 50000,
				positions: [purchase('eth', '2026-02-01', 1, 2200)],
				history: prices(2000),
			},
			{
				asset: { id: 'sol', name: 'Solana', ticker: 'SOL', currency: 'USD' },
				pieces: 5,
				price: 80,
				pricedAt: generatedAt,
				amounts: amounts(200, 400),
				currentValueCzk: 10000,
				positions: [purchase('sol', '2026-01-03', 5, 40)],
				history: [],
			},
		],
	};
}

export function closedCryptoFixture(
	rates: ExchangeRatesMode,
): ClosedCryptoPortfolio {
	const total = amounts(rates === 'closing' ? 25000 : 23000, 30000);
	return {
		...base,
		total,
		rates,
		items: [
			{
				asset: { id: 'btc', name: 'Bitcoin', ticker: 'BTC', currency: 'USD' },
				purchase: purchase('sold', '2025-01-12', 0.02, 50000),
				saleDate: '2026-03-05',
				salePrice: 60000,
				brokerProceeds: { amount: 1200, currency: 'USD' },
				amountsCzk: total,
			},
		],
	};
}

export function portuFixture(): PortuPortfolio {
	return {
		...base,
		total: summary.portu,
		items: [
			{
				id: 'growth',
				name: 'Dlouhodobé portfolio',
				currency: 'CZK',
				startDate: '2025-10-01',
				startInvestment: 10000,
				monthlyIncrease: 2500,
				amounts: amounts(40000, 50000),
				history: Array.from({ length: 25 }, (_, i) => ({
					date: new Date(
						Date.UTC(2025, 9 + Math.floor(i / 2), i % 2 === 0 ? 1 : 15),
					)
						.toISOString()
						.slice(0, 10),
					investedAmount: 10000 + Math.floor(i / 2) * 2500,
					currentValue:
						10000 +
						Math.floor(i / 2) * 2500 +
						Math.round(i * 360 + Math.sin(i * 2) * 1200),
				})),
			},
			{
				id: 'reserve',
				name: 'Investiční rezerva',
				currency: 'EUR',
				startDate: '2026-05-01',
				startInvestment: 400,
				monthlyIncrease: 0,
				amounts: amounts(400, 500),
				history: [
					{ date: '2026-05-01', currentValue: 400, investedAmount: 400 },
				],
			},
		],
	};
}

function monthly(month: number, value: number): GoalProgress {
	const prefix = '2026-' + String(month).padStart(2, '0') + '-';
	const endDate = new Date(Date.UTC(2026, month, 0)).toISOString().slice(0, 10);
	const status = month < 10 ? 'closed' : month === 10 ? 'active' : 'planned';
	return {
		goal: {
			id: prefix + 'goal',
			type: 'monthly_income',
			currency: 'CZK',
			name: null,
			unit: 'currency',
			pace: null,
			repeatable: 'monthly',
			startDate: prefix + '01',
			endDate,
			valueAtStart: 0,
			currentValue: value,
			targetValue: 50000,
			completionPercent: value / 500,
			remainingAmount: 50000 - value,
			updatedAt: generatedAt,
		},
		status,
		finalValue: status === 'closed' ? value : null,
		history:
			status === 'planned'
				? []
				: [
						{ date: prefix + '01', value: 0 },
						{ date: prefix + '15', value: 35000 },
						{ date: status === 'active' ? prefix + '25' : endDate, value },
					],
	};
}

export function goalsFixture(year = 2026): GoalOverview {
	const current = year === 2026;
	const history = [
		665000, 680000, 710000, 738000, 770000, 792000, 830000, 844000, 850000,
		875000, 930000, 1050000,
	]
		.slice(0, current ? 10 : 12)
		.map((value, index) => ({
			date: year + '-' + String(index + 1).padStart(2, '0') + '-24',
			value,
			plannedValue: 650000 + ((index + 1) / 12) * 350000,
		}));
	const value = history.at(-1)!.value;
	const annual: GoalProgress = {
		goal: {
			id: 'annual-' + year,
			type: 'total_invested_amount',
			currency: 'CZK',
			name: null,
			unit: 'currency',
			pace: current
				? {
						elapsedPercent: 80,
						plannedValue: 930000,
						requiredMonthly: (1000000 - value) / 3,
						projectedValue: null,
					}
				: null,
			repeatable: null,
			startDate: year + '-01-01',
			endDate: year + '-12-31',
			valueAtStart: 650000,
			currentValue: value,
			targetValue: 1000000,
			completionPercent: (value - 650000) / 3500,
			remainingAmount: 1000000 - value,
			updatedAt: generatedAt,
		},
		status: current ? 'active' : 'closed',
		finalValue: current ? null : value,
		history,
	};
	const performance: GoalProgress = {
		goal: {
			...annual.goal,
			id: 'twr-' + year,
			type: 'annual_performance',
			name: 'Můj roční výnos',
			unit: 'percent',
			repeatable: 'yearly',
			valueAtStart: 0,
			currentValue: -2,
			targetValue: 8,
			remainingAmount: 10,
			completionPercent: -25,
			pace: {
				elapsedPercent: 80,
				plannedValue: 6.4,
				requiredMonthly: null,
				projectedValue: null,
			},
		},
		status: 'active',
		finalValue: null,
		history: [
			{ date: year + '-01-01', value: 0, plannedValue: 0 },
			{ date: year + '-10-24', value: -2, plannedValue: 6.4 },
		],
	};
	const annualResults = current
		? {
				active: 2,
				activeAboveTarget: 0,
				successful: 0,
				closed: 0,
				successRate: null,
			}
		: {
				active: 0,
				activeAboveTarget: 0,
				successful: 1,
				closed: 1,
				successRate: 100,
			};
	const series = [
		58000, 50000, 32000, 52000, 55500, 67000, 61000, 45000, 54000, 52000, 0,
	].map((v, i) => monthly(i + 1, v));
	const results = {
		active: 1,
		activeAboveTarget: 1,
		successful: 7,
		closed: 9,
		successRate: (7 / 9) * 100,
	};
	return {
		generatedAt,
		year,
		years: [2025, 2026],
		annualResults,
		results: current ? { ...results, active: 3 } : annualResults,
		monthly: current
			? [
					{
						name: 'Měsíční příjem z práce',
						longestStreak: 4,
						results,
						months: [...series.map((item) => [item.goal.id]), []],
					},
				]
			: [],
		items: current ? [annual, performance, ...series.reverse()] : [annual],
	};
}
