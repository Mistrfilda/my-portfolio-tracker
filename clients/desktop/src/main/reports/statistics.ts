import type {
	PeriodAsset,
	PeriodDividend,
	PeriodReport,
	PeriodReportHeader,
	PeriodReportPage,
	PortfolioStatistics,
	StatisticPeriod,
} from '../../shared/statistics';
import {
	currency,
	date,
	invalid,
	list,
	nullable,
	number,
	object,
	string,
	timestamp,
	uuid,
} from '../api/contracts';
import { integer } from '../dashboard/contracts';
import { balanceHistory } from './assets';
import { flag, parseReportPage, reportYear } from './contracts';

function period(data: Record<string, unknown>) {
	const from = date(data.from);
	const to = date(data.to);
	if (from > to) return invalid();
	const summary = object(data.summary);
	return {
		from,
		to,
		summary: {
			investedAtStart: number(summary.investedAtStart),
			investedAtEnd: number(summary.investedAtEnd),
			valueAtStart: number(summary.valueAtStart),
			valueAtEnd: number(summary.valueAtEnd),
			periodProfit: number(summary.periodProfit),
			realizedProfit: number(summary.realizedProfit),
			netDividends: number(summary.netDividends),
			totalProfit: number(summary.totalProfit),
			timeWeightedReturnPercent: number(summary.timeWeightedReturnPercent),
			annualizedTimeWeightedReturnPercent: nullable(
				summary.annualizedTimeWeightedReturnPercent,
				number,
			),
			moneyWeightedReturnPercent: nullable(
				summary.moneyWeightedReturnPercent,
				number,
			),
			xirrPercent: nullable(summary.xirrPercent, number),
		},
	};
}

export function parseStatistics(input: unknown): PortfolioStatistics {
	const data = object(input);
	if (data.currency !== 'CZK') return invalid();
	const keys = new Set<string>();
	const items = list<StatisticPeriod>(
		data.items,
		(v) => {
			const row = object(v);
			const year = reportYear(row.year);
			const month = nullable(row.month, (m) => integer(m, 1, 12));
			const key =
				month === null
					? String(year)
					: year + '-' + String(month).padStart(2, '0');
			const values = period(row);
			if (
				keys.has(key) ||
				!values.from.startsWith(key) ||
				!values.to.startsWith(key)
			)
				return invalid();
			keys.add(key);
			return { year, month, ...values };
		},
		10000,
	);
	if (items.some((item) => !keys.has(String(item.year)))) return invalid();
	return { generatedAt: timestamp(data.generatedAt), currency: 'CZK', items };
}

function header(input: unknown): PeriodReportHeader {
	const item = object(input);
	const requestedFrom = date(item.requestedFrom);
	const requestedTo = date(item.requestedTo);
	const status = item.status;
	if (
		requestedFrom > requestedTo ||
		(status !== 'queued' &&
			status !== 'processing' &&
			status !== 'completed' &&
			status !== 'failed')
	)
		return invalid();
	return {
		id: uuid(item.id),
		status,
		requestedFrom,
		requestedTo,
		createdAt: timestamp(item.createdAt),
	};
}

export function parsePeriodReports(
	input: unknown,
	page: number,
): PeriodReportPage {
	return parseReportPage(input, page, header);
}

function asset(input: unknown): PeriodAsset {
	const data = object(input);
	const kind = data.kind;
	if (kind !== 'stock' && kind !== 'crypto' && kind !== 'portu')
		return invalid();
	return {
		name: string(data.name),
		ticker: nullable(data.ticker, string),
		kind,
		priceChangePercent: nullable(data.priceChangePercent, number),
		valueAtStart: nullable(data.valueAtStart, number),
		valueAtEnd: nullable(data.valueAtEnd, number),
		purchases: number(data.purchases),
		sales: number(data.sales),
		netDividends: number(data.netDividends),
		contribution: nullable(data.contribution, number),
		warnings: list(data.warnings, string, 1000),
	};
}

function dividend(input: unknown): PeriodDividend {
	const data = object(input);
	return {
		name: string(data.name),
		ticker: string(data.ticker),
		exDate: date(data.exDate),
		paymentDate: nullable(data.paymentDate, date),
		pieces: integer(data.pieces, 0, Number.MAX_SAFE_INTEGER),
		currency: currency(data.currency),
		grossAmount: number(data.grossAmount),
		netAmount: number(data.netAmount),
		netAmountCzk: nullable(data.netAmountCzk, number),
	};
}

export function parsePeriodReport(input: unknown, id: string): PeriodReport {
	const data = object(input);
	const report = header(data.report);
	const range = period(data);
	if (
		data.currency !== 'CZK' ||
		report.id !== id ||
		report.status !== 'completed' ||
		range.from < report.requestedFrom ||
		range.to > report.requestedTo
	)
		return invalid();
	const history = balanceHistory(data.history);
	if (history.some((item) => item.date < range.from || item.date > range.to))
		return invalid();
	const dividends = object(data.dividends);
	return {
		...range,
		report,
		generatedAt: timestamp(data.generatedAt),
		currency: 'CZK',
		finishedAt: timestamp(data.finishedAt),
		partial: flag(data.partial),
		warnings: list(data.warnings, string, 10000),
		history,
		assets: list(data.assets, asset, 10000),
		dividends: {
			gross: number(dividends.gross),
			tax: number(dividends.tax),
			net: number(dividends.net),
			items: list(dividends.items, dividend, 20000),
		},
	};
}
