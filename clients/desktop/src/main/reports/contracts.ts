import type {
	ClosedAmounts,
	ClosedPortfolio,
	DividendBasis,
	DividendCalendar,
	ExchangeRatesMode,
	StockSale,
	SystemOverview,
} from '../../shared/reports';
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
} from '../api/contracts';
import { integer, parseDividend, stock } from '../dashboard/contracts';

export function reportPage(value: unknown) {
	return integer(value, 1, 1_000_000);
}

export function parseReportPage<T extends { id: string }>(
	input: unknown,
	page: number,
	header: (item: unknown) => T,
	pageSize = 10,
) {
	const data = object(input);
	const items = list(data.items, header, pageSize);
	if (
		reportPage(data.page) !== page ||
		new Set(items.map((item) => item.id)).size !== items.length
	)
		return invalid();
	return {
		generatedAt: timestamp(data.generatedAt),
		page,
		hasMore: flag(data.hasMore),
		items,
	};
}

export function reportYear(value: unknown): number {
	return integer(value, 1900, 9999);
}

function count(value: unknown) {
	return integer(value, 0, Number.MAX_SAFE_INTEGER);
}

export function parseSystemOverview(input: unknown): SystemOverview {
	const data = object(input);
	return {
		generatedAt: timestamp(data.generatedAt),
		priceTotal: count(data.priceTotal),
		priceCount: count(data.priceCount),
		dividendTotal: count(data.dividendTotal),
		dividendCount: nullable(data.dividendCount, count),
		valuationTotal: count(data.valuationTotal),
		valuationCount: nullable(data.valuationCount, count),
		analystTargetCount: nullable(data.analystTargetCount, count),
		twelveDataUpdatedAt: nullable(data.twelveDataUpdatedAt, timestamp),
		pseUpdatedAt: nullable(data.pseUpdatedAt, timestamp),
		puppeteerUpdatedAt: nullable(data.puppeteerUpdatedAt, timestamp),
		dividendsUpdatedAt: nullable(data.dividendsUpdatedAt, timestamp),
		valuationsUpdatedAt: nullable(data.valuationsUpdatedAt, timestamp),
		cnbCurrencyCount: nullable(data.cnbCurrencyCount, count),
		ecbCurrencyCount: nullable(data.ecbCurrencyCount, count),
		cryptoPriceCount: nullable(data.cryptoPriceCount, count),
		industryCount: nullable(data.industryCount, count),
		monitoringEnabledAt: nullable(data.monitoringEnabledAt, timestamp),
		expenseTagsProcessedAt: nullable(data.expenseTagsProcessedAt, timestamp),
		phpDeployVersion: string(data.phpDeployVersion),
		nginxDeployVersion: string(data.nginxDeployVersion),
	};
}

function amounts(value: unknown): ClosedAmounts {
	const data = object(value);
	return {
		cost: number(data.cost),
		proceeds: number(data.proceeds),
		gain: number(data.gain),
		dividends: number(data.dividends),
		result: number(data.result),
		returnPercent: nullable(data.returnPercent, number),
	};
}

function sale(value: unknown): StockSale {
	const data = object(value);
	return {
		id: string(data.id),
		purchaseDate: date(data.purchaseDate),
		saleDate: date(data.saleDate),
		holdingDays: count(data.holdingDays),
		pieces: count(data.pieces),
		purchasePrice: number(data.purchasePrice),
		salePrice: number(data.salePrice),
		broker: nullable(data.broker, string),
		brokerCurrency: currency(data.brokerCurrency),
		brokerCost: number(data.brokerCost),
		brokerProceeds: number(data.brokerProceeds),
		costCzk: number(data.costCzk),
		proceedsCzk: number(data.proceedsCzk),
		gainCzk: number(data.gainCzk),
	};
}

export function parseClosed(
	value: unknown,
	year: number | null,
	rates: ExchangeRatesMode,
): ClosedPortfolio {
	const data = object(value);
	if (data.rates !== rates || data.year !== year) return invalid();
	const items = list(
		data.items,
		(value) => {
			const item = object(value);
			const sales = list(item.sales, sale, 10000);
			if (
				!sales.length ||
				(year !== null &&
					sales.some((s) => Number(s.saleDate.slice(0, 4)) !== year))
			)
				return invalid();
			return {
				stock: stock(item.stock),
				currency: currency(item.currency),
				pieces: count(item.pieces),
				lastSale: date(item.lastSale),
				totals: amounts(item.totals),
				sales,
			};
		},
		5000,
	);
	const yearlyGains = list(
		data.yearlyGains,
		(value) => {
			const entry = object(value);
			return { year: reportYear(entry.year), gain: number(entry.gain) };
		},
		500,
	);
	if (
		new Set(items.map((item) => item.stock.id)).size !== items.length ||
		new Set(yearlyGains.map((item) => item.year)).size !== yearlyGains.length
	)
		return invalid();
	return {
		generatedAt: timestamp(data.generatedAt),
		year,
		rates,
		totals: amounts(data.totals),
		yearlyGains,
		items,
	};
}

export function flag(value: unknown) {
	return typeof value === 'boolean' ? value : invalid();
}

export function parseCalendar(
	value: unknown,
	requestedYear: number | null,
	basis: DividendBasis,
): DividendCalendar {
	const data = object(value);
	const generatedAt = timestamp(data.generatedAt);
	const year = reportYear(data.year);
	if (
		data.basis !== basis ||
		year !== (requestedYear ?? Number(generatedAt.slice(0, 4)))
	)
		return invalid();
	const months = list(
		data.months,
		(value) => {
			const month = object(value);
			return {
				paid: number(month.paid),
				expected: number(month.expected),
				items: list(
					month.items,
					(value) => {
						const item = object(value);
						const expected = flag(item.expected);
						if (!expected && item.date === null) return invalid();
						return {
							name: string(item.name),
							date: nullable(item.date, date),
							amount: number(item.amount),
							expected,
						};
					},
					5000,
				),
			};
		},
		12,
	);
	if (
		months.length !== 12 ||
		months.some((month, index) =>
			month.items.some(
				(item) =>
					item.date &&
					(Number(item.date.slice(0, 4)) !== year ||
						Number(item.date.slice(5, 7)) !== index + 1),
			),
		)
	)
		return invalid();
	return {
		generatedAt,
		year,
		basis,
		hasForecast: flag(data.hasForecast),
		paid: number(data.paid),
		expected: number(data.expected),
		previous: number(data.previous),
		growthPercent: nullable(data.growthPercent, number),
		missingRate: count(data.missingRate),
		unknownDate: count(data.unknownDate),
		months,
		records: list(
			data.records,
			(value) => {
				const record = parseDividend(value);
				const raw = object(value);
				const type = object(raw.dividend).type;
				if (type !== 'regular' && type !== 'special') return invalid();
				if (Number((record[basis] ?? record.exDate).slice(0, 4)) !== year)
					return invalid();
				return {
					...record,
					type,
					piecesHeldAtExDate: count(raw.piecesHeldAtExDate),
				};
			},
			10000,
		),
	};
}
