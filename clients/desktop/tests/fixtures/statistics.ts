import type {
	PeriodReport,
	PeriodReportHeader,
	PeriodReportPage,
	PortfolioStatistics,
	StatisticPeriod,
} from '../../src/shared/statistics';
import { history, summary } from './dashboard';

const { generatedAt } = summary;

export function statisticsFixture(): PortfolioStatistics {
	const items = history.periods.map<StatisticPeriod>((p) => {
		const { month, year } = p;
		const from = new Date(Date.UTC(year, (month ?? 1) - 1, 1))
			.toISOString()
			.slice(0, 10);
		const to =
			year === 2026 && (!month || month === 10)
				? '2026-10-24'
				: new Date(Date.UTC(year, month ?? 12, 0)).toISOString().slice(0, 10);
		const periodProfit =
			p.profitIncludingIncome - p.netDividends - p.realizedProfit;
		const deposits = month ? 10000 : 100000;
		return {
			year,
			month,
			from,
			to,
			summary: {
				investedAtStart: p.investedAmount - deposits,
				investedAtEnd: p.investedAmount,
				valueAtStart: p.currentValue - deposits - periodProfit,
				valueAtEnd: p.currentValue,
				periodProfit,
				netDividends: p.netDividends,
				realizedProfit: p.realizedProfit,
				totalProfit: p.profitIncludingIncome,
				timeWeightedReturnPercent: p.timeWeightedReturnPercent,
				annualizedTimeWeightedReturnPercent: month
					? null
					: year === 2026
						? 11.2
						: 8.1,
				moneyWeightedReturnPercent: month ? null : year === 2026 ? 9.5 : 8.15,
				xirrPercent: month ? null : year === 2026 ? 10.4 : 8.33,
			},
		};
	});
	const december = items.at(-1)!;
	for (const [i, result] of [
		15, -10, 4, 36, -13, 27, 17, 28, -33, 8, -7.15,
	].entries()) {
		const month = 11 - i;
		const investedAtStart = december.summary.investedAtStart - (i + 1) * 10000;
		const valueAtEnd = items.at(-1)!.summary.valueAtStart;
		items.push({
			...december,
			month,
			from: '2025-' + String(month).padStart(2, '0') + '-01',
			to: new Date(Date.UTC(2025, month, 0)).toISOString().slice(0, 10),
			summary: {
				...december.summary,
				investedAtStart,
				investedAtEnd: investedAtStart + 10000,
				valueAtEnd,
				valueAtStart: valueAtEnd - 10000 - result * 1000 + 1200,
				netDividends: 1200,
				periodProfit: result * 1000 - 1200,
				totalProfit: result * 1000,
				timeWeightedReturnPercent: result / 9,
			},
		});
	}
	return { generatedAt, currency: 'CZK', items };
}

export function reportsFixture(page = 1): PeriodReportPage {
	const states: PeriodReportHeader['status'][] = [
		'completed',
		'processing',
		'completed',
		'failed',
		'queued',
		'completed',
		'completed',
		'completed',
		'completed',
		'completed',
		'queued',
	];
	return {
		generatedAt,
		page,
		hasMore: page === 1,
		items: states
			.map((status, i) => ({
				status,
				id: '00000000-0000-4000-8000-' + String(i + 1).padStart(12, '0'),
				createdAt: new Date(Date.UTC(2026, 9, 25 - i, 8)).toISOString(),
				requestedFrom: '2026-01-01',
				requestedTo: new Date(Date.UTC(2026, 9, 24 - i))
					.toISOString()
					.slice(0, 10),
			}))
			.slice((page - 1) * 10, page * 10),
	};
}

export function periodFixture(): PeriodReport {
	const first = statisticsFixture().items[0]!;
	const company = { name: 'Example Technology', ticker: 'EXM' };
	const base = {
		kind: 'stock' as const,
		...company,
		valueAtStart: 500000,
		valueAtEnd: 636500,
		purchases: 60000,
		sales: 0,
		netDividends: 25075,
		priceChangePercent: 15.3,
		contribution: 101575,
		warnings: [],
	};
	return {
		generatedAt,
		currency: 'CZK',
		report: reportsFixture().items[0]!,
		from: '2026-01-02',
		to: first.to,
		finishedAt: generatedAt,
		summary: first.summary,
		partial: true,
		warnings: ['Pro jednu dividendu chybí historický měnový kurz.'],
		history: [
			{ date: '2026-01-02', currentValue: 1020000, investedAmount: 900000 },
			...history.ranges
				.find((range) => range.label === '1R')!
				.points.filter((point) => point.date >= '2026-01-03'),
		],
		assets: [
			base,
			{
				...base,
				kind: 'crypto',
				name: 'Bitcoin',
				ticker: 'BTC',
				valueAtStart: 300000,
				valueAtEnd: 326000,
				purchases: 30000,
				netDividends: 0,
				priceChangePercent: -1.33,
				contribution: -4000,
			},
			{
				...base,
				kind: 'portu',
				name: 'Dlouhodobé portfolio',
				ticker: null,
				valueAtStart: 220000,
				valueAtEnd: 250000,
				purchases: 10000,
				netDividends: 0,
				priceChangePercent: null,
				contribution: 20000,
			},
			{
				...base,
				name: 'Example Energy',
				ticker: 'ENE',
				valueAtStart: null,
				valueAtEnd: 0,
				netDividends: 0,
				contribution: null,
				priceChangePercent: null,
				purchases: 0,
				warnings: ['Chybí historická cena.'],
			},
		],
		dividends: {
			gross: 29500,
			net: 25075,
			tax: 4425,
			items: [
				{
					...company,
					exDate: '2026-04-04',
					paymentDate: '2026-04-30',
					pieces: 500,
					currency: 'USD',
					grossAmount: 1250,
					netAmount: 1062.5,
					netAmountCzk: 25075,
				},
				{
					name: 'Example Energy',
					ticker: 'ENE',
					exDate: '2026-10-10',
					paymentDate: null,
					pieces: 25,
					currency: 'EUR',
					grossAmount: 10,
					netAmount: 8.5,
					netAmountCzk: null,
				},
			],
		},
	};
}
