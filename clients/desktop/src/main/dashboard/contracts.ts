import type {
	CompanyDividend,
	DashboardHistory,
	DashboardSummary,
	DividendYear,
	ExchangeRate,
	HistoryRange,
	PerformancePeriod,
	PortfolioDividend,
	PortfolioGoal,
	StockMover,
	StockReference,
} from '../../shared/dashboard';

import {
	amounts,
	currency,
	date,
	invalid,
	list,
	nullable,
	number,
	object,
	string,
	timestamp,
} from '../api/contracts';

export function integer(value: unknown, min: number, max: number): number {
	const n = number(value);
	return Number.isInteger(n) && n >= min && n <= max ? n : invalid();
}

function dividendYear(value: unknown): DividendYear {
	const data = object(value);
	return {
		year: integer(data.year, 1000, 9999),
		grossAmount: number(data.grossAmount),
		netAmount: number(data.netAmount),
	};
}

export function stock(value: unknown): StockReference {
	const data = object(value);
	return {
		id: string(data.id),
		name: string(data.name),
		ticker: string(data.ticker),
	};
}

function mover(value: unknown): StockMover {
	const data = object(value);
	return {
		stock: stock(data.stock),
		changePercent: number(data.changePercent),
	};
}

function parseMovers(value: unknown) {
	const movers = object(value);
	return {
		best: list(movers.best, mover, 4),
		worst: list(movers.worst, mover, 4),
	};
}

function parseDownloads(value: unknown) {
	const data = object(value);
	return {
		latest: nullable(data.latest, timestamp),
		oldest: nullable(data.oldest, timestamp),
		missing: integer(data.missing, 0, Number.MAX_SAFE_INTEGER),
	};
}

export function parseSummary(value: unknown): DashboardSummary {
	const data = object(value);
	if (data.currency !== 'CZK') return invalid();
	const stocks = object(data.stocks);
	const dividends = object(data.dividends);
	const prices =
		data.priceDownloads === undefined ? null : object(data.priceDownloads);
	return {
		generatedAt: timestamp(data.generatedAt),
		currency: 'CZK',
		total: amounts(data.total),
		stocks: {
			amounts: amounts(stocks.amounts),
			closedPositionsProfitIncludingDividends: number(
				stocks.closedPositionsProfitIncludingDividends,
			),
			byTradingCurrency: list(
				stocks.byTradingCurrency,
				(value) => {
					const item = object(value);
					return {
						currency: currency(item.currency),
						currentValue: number(item.currentValue),
					};
				},
				6,
			),
		},
		crypto: amounts(data.crypto),
		portu: amounts(data.portu),
		dividends: {
			byYear: list(dividends.byYear, dividendYear, 1000),
			remainingForecast: nullable(dividends.remainingForecast, dividendYear),
		},
		performance: nullable(data.performance, (value) => {
			const item = object(value);
			return {
				from: nullable(item.from, date),
				to: nullable(item.to, date),
				timeWeightedReturnPercent: number(item.timeWeightedReturnPercent),
				annualizedTimeWeightedReturnPercent: nullable(
					item.annualizedTimeWeightedReturnPercent,
					number,
				),
				moneyWeightedReturnPercent: nullable(
					item.moneyWeightedReturnPercent,
					number,
				),
				xirrPercent: nullable(item.xirrPercent, number),
			};
		}),
		stockMovers: parseMovers(data.stockMovers),
		...(data.weeklyMovers === undefined
			? {}
			: { weeklyMovers: parseMovers(data.weeklyMovers) }),
		...(data.monthlyMovers === undefined
			? {}
			: { monthlyMovers: parseMovers(data.monthlyMovers) }),
		...(prices
			? {
					priceDownloads: {
						stocks: parseDownloads(prices.stocks),
						crypto: parseDownloads(prices.crypto),
						portu: nullable(prices.portu, date),
					},
				}
			: {}),
	};
}

function historyRange(value: unknown): HistoryRange {
	const data = object(value);
	const label = string(data.label);
	if (!['1T', '1M', '6M', '1R', '3R', 'Vše'].includes(label)) return invalid();
	const points = list(
		data.points,
		(value) => {
			const point = object(value);
			return {
				date: date(point.date),
				currentValue: number(point.currentValue),
				investedAmount: number(point.investedAmount),
			};
		},
		1200,
	);
	if (
		points.length < 2 ||
		points.some(
			(point, index) => index > 0 && point.date < points[index - 1]!.date,
		)
	)
		return invalid();
	return {
		label: label as HistoryRange['label'],
		timeWeightedReturnPercent: nullable(data.timeWeightedReturnPercent, number),
		points,
	};
}

function period(value: unknown): PerformancePeriod {
	const data = object(value);
	return {
		year: integer(data.year, 1000, 9999),
		month: nullable(data.month, (month) => integer(month, 1, 12)),
		currentValue: number(data.currentValue),
		investedAmount: number(data.investedAmount),
		profitIncludingIncome: number(data.profitIncludingIncome),
		realizedProfit: number(data.realizedProfit),
		netDividends: number(data.netDividends),
		timeWeightedReturnPercent: number(data.timeWeightedReturnPercent),
	};
}

export function parseHistory(value: unknown): DashboardHistory {
	const data = object(value);
	const ranges = list(data.ranges, historyRange, 6);
	const periods = list(data.periods, period, 1300);
	if (
		new Set(ranges.map((range) => range.label)).size !== ranges.length ||
		new Set(periods.map((row) => row.year + '-' + row.month)).size !==
			periods.length
	)
		return invalid();
	return {
		yearReturnPercent: nullable(data.yearReturnPercent, number),
		monthReturnPercent: nullable(data.monthReturnPercent, number),
		ranges,
		periods,
	};
}

export function companyDividend(value: unknown): CompanyDividend {
	const data = object(value);
	return {
		id: string(data.id),
		stock: stock(data.stock),
		exDate: date(data.exDate),
		paymentDate: nullable(data.paymentDate, date),
		currency: currency(data.currency),
		grossAmountPerShare: number(data.grossAmountPerShare),
		netAmountPerShare: number(data.netAmountPerShare),
	};
}

export function parseCompanyDividends(value: unknown): CompanyDividend[] {
	return list(object(value).items, companyDividend, 8);
}

export function parseDividend(value: unknown): PortfolioDividend {
	const data = object(value);
	const dividend = object(data.dividend);
	if (typeof data.reinvested !== 'boolean') return invalid();
	return {
		id: string(data.id),
		stock: stock(dividend.stock),
		exDate: date(dividend.exDate),
		paymentDate: nullable(dividend.paymentDate, date),
		currency: currency(data.currency),
		grossAmount: number(data.grossAmount),
		netAmount: number(data.netAmount),
		reinvested: data.reinvested,
	};
}

export function parseDividends(value: unknown): PortfolioDividend[] {
	return list(object(value).items, parseDividend, 8);
}

export function parseGoals(value: unknown): PortfolioGoal[] {
	return list(object(value).items, parseGoal, 1000);
}

export function parseGoal(value: unknown): PortfolioGoal {
	const data = object(value);
	const type = string(data.type);
	if (
		![
			'total_invested_amount',
			'total_income',
			'total_dividend_amount',
			'monthly_income',
			'portfolio_value',
			'annual_performance',
			'own_contributions',
			'average_monthly_dividend',
		].includes(type) ||
		(data.repeatable !== null &&
			data.repeatable !== 'monthly' &&
			data.repeatable !== 'quarterly' &&
			data.repeatable !== 'yearly' &&
			data.repeatable !== 'weekly')
	)
		return invalid();
	const startDate = date(data.startDate);
	const endDate = date(data.endDate);
	if (endDate < startDate) return invalid();
	const unit = type === 'annual_performance' ? 'percent' : 'currency';
	if (data.unit !== undefined && data.unit !== unit) return invalid();
	const name = nullable(data.name ?? null, string);
	if (name !== null && [...name].length > 100) return invalid();
	const pace = nullable(data.pace ?? null, (value) => {
		const item = object(value);
		const elapsedPercent = number(item.elapsedPercent);
		if (elapsedPercent < 0 || elapsedPercent > 100) return invalid();
		return {
			elapsedPercent,
			plannedValue: number(item.plannedValue),
			requiredMonthly: nullable(item.requiredMonthly, number),
			projectedValue: nullable(item.projectedValue, number),
		};
	});
	return {
		id: string(data.id),
		name,
		unit,
		pace,
		type: type as PortfolioGoal['type'],
		currency: currency(data.currency),
		startDate,
		endDate,
		repeatable: data.repeatable,
		valueAtStart: number(data.valueAtStart),
		currentValue: number(data.currentValue),
		targetValue: number(data.targetValue),
		completionPercent: number(data.completionPercent),
		remainingAmount: number(data.remainingAmount),
		updatedAt: timestamp(data.updatedAt),
	};
}

export function parseRates(value: unknown): ExchangeRate[] {
	const rates = list<ExchangeRate>(
		object(value).items,
		(value) => {
			const data = object(value);
			const rate = number(data.rate);
			if (rate <= 0 || (data.source !== 'CNB' && data.source !== 'ECB'))
				return invalid();
			return {
				fromCurrency: currency(data.fromCurrency),
				toCurrency: currency(data.toCurrency),
				rate,
				forDate: date(data.forDate),
				updatedAt: timestamp(data.updatedAt),
				source: data.source,
			};
		},
		12,
	);
	if (
		rates.length !== 12 ||
		new Set(rates.map((rate) => rate.fromCurrency + rate.toCurrency)).size !==
			12
	)
		return invalid();
	return rates;
}
