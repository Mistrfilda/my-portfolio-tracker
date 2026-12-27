import type {
	AnnouncementPage,
	DividendScenario,
	DividendScenarios,
	ForecastAmount,
	ForecastDetail,
	ForecastTotals,
	Fundamentals,
} from '../../shared/insights';
import { dividendTrends } from '../../shared/insights';
import type { OrderOptions } from '../../shared/portfolio';
import {
	currency,
	date,
	invalid,
	list,
	nullable,
	number,
	object,
	option,
	string,
	timestamp,
	uuid,
} from '../api/contracts';
import { companyDividend, integer, stock } from '../dashboard/contracts';
import { flag, parseReportPage, reportPage, reportYear } from './contracts';

export function announcementsPath(input: unknown) {
	const data = object(input);
	if (typeof data.search !== 'string' || data.search.length > 100)
		return invalid();
	const params = new URLSearchParams({
		page: String(reportPage(data.page)),
		filter: option(data.filter, ['all', 'held']),
		sort: option(data.sort, ['exDate', 'paymentDate', 'stock']),
	});
	if (data.search.trim()) params.set('search', data.search.trim());
	return 'portfolio/dividends/announcements?' + params.toString();
}

export function parseAnnouncements(
	input: unknown,
	page: number,
): AnnouncementPage {
	return parseReportPage(
		input,
		page,
		(item) => {
			const data = object(item);
			return {
				...companyDividend(item),
				declarationDate: nullable(data.declarationDate, date),
				type: option(data.type, ['regular', 'special']),
				taxPercent: nullable(data.taxPercent, number),
			};
		},
		30,
	);
}

function scenario(input: unknown): DividendScenario {
	const data = object(input);
	return {
		id: uuid(data.id),
		year: reportYear(data.year),
		trend: string(data.trend),
		trendCode: option(data.trendCode, dividendTrends),
		state: option(data.state, [
			'pending',
			'recalculating',
			'recalculating_in_progress',
			'finished',
		]),
		isDefault: flag(data.isDefault),
		calculatedAt: nullable(data.calculatedAt, timestamp),
	};
}

export function parseScenarios(input: unknown): DividendScenarios {
	const data = object(input);
	return {
		generatedAt: timestamp(data.generatedAt),
		items: list(data.items, scenario, 1000),
	};
}

function amount(input: unknown): ForecastAmount {
	const data = object(input);
	return { net: number(data.net), gross: number(data.gross) };
}

function totals(input: unknown): ForecastTotals {
	const data = object(input);
	return {
		currency: currency(data.currency),
		annual: amount(data.annual),
		received: amount(data.received),
		remaining: amount(data.remaining),
	};
}

const monthNumber = (value: unknown) => integer(value, 1, 12);

export function parseForecast(input: unknown, id: string): ForecastDetail {
	const data = object(input);
	const summary = scenario(data.scenario);
	const totalCzk = totals(data.totalCzk);
	if (summary.id !== id || totalCzk.currency !== 'CZK') return invalid();
	const months = list(
		data.months,
		(input) => {
			const entry = object(input);
			return {
				month: monthNumber(entry.month),
				totalCzk: nullable(entry.totalCzk, amount),
				items: list(
					entry.items,
					(input) => {
						const item = object(input);
						return {
							stock: stock(item.stock),
							currency: currency(item.currency),
							confirmed: flag(item.confirmed),
							amount: amount(item.amount),
						};
					},
					10000,
				),
			};
		},
		12,
	);
	if (months.length !== 12 || months.some((entry, i) => entry.month !== i + 1))
		return invalid();
	return {
		generatedAt: timestamp(data.generatedAt),
		scenario: summary,
		totalCzk,
		months,
		byCurrency: list(data.byCurrency, totals, 6),
		records: list(
			data.records,
			(input) => {
				const row = object(input);
				return {
					recordId: uuid(row.recordId),
					stock: stock(row.stock),
					pieces: integer(row.pieces, 0, Number.MAX_SAFE_INTEGER),
					usualMonths: list(row.usualMonths, monthNumber, 12),
					receivedMonths: list(row.receivedMonths, monthNumber, 100),
					receivedPerShare: amount(row.receivedPerShare),
					remainingPerShare: amount(row.remainingPerShare),
					annualPerShare: amount(row.annualPerShare),
					customNet: nullable(row.customNet, number),
					customGross: nullable(row.customGross, number),
					special: nullable(row.special, number),
					specialGross: nullable(row.specialGross, number),
					totals: totals(row.totals),
				};
			},
			10000,
		),
	};
}

export function parseFundamentals(input: unknown): Fundamentals {
	const data = object(input);
	const columns = list(
		data.columns,
		(v) => {
			const column = object(v);
			return {
				key: string(column.key),
				label: string(column.label),
				group: string(column.group),
				kind: option(column.kind, ['float', 'text', 'percentage', 'amount']),
			};
		},
		250,
	);
	const keys = new Set(columns.map((column) => column.key));
	if (keys.size !== columns.length) return invalid();
	return {
		generatedAt: timestamp(data.generatedAt),
		columns,
		companies: list(
			data.companies,
			(input) => {
				const company = object(input);
				const values = list(
					company.values,
					(input) => {
						const cell = object(input);
						return {
							key: string(cell.key),
							number: nullable(cell.number, number),
							text: cell.text === '' ? null : nullable(cell.text, string),
							currency: nullable(cell.currency, currency),
							amountCzk: nullable(cell.amountCzk, number),
						};
					},
					columns.length,
				);
				if (
					values.some((cell) => !keys.has(cell.key)) ||
					new Set(values.map((cell) => cell.key)).size !== values.length
				)
					return invalid();
				return {
					stock: stock(company.stock),
					importedAt: nullable(company.importedAt, timestamp),
					values,
				};
			},
			10000,
		),
	};
}

export function parseOrderOptions(input: unknown): OrderOptions {
	const data = object(input);
	return {
		generatedAt: timestamp(data.generatedAt),
		stocks: list(
			data.stocks,
			(input) => {
				const entry = object(input);
				const ref = stock(entry.stock);
				return {
					stock: { ...ref, id: uuid(ref.id) },
					currency: currency(entry.currency),
					exchange: string(entry.exchange),
				};
			},
			20000,
		),
		accounts: list(
			data.accounts,
			(input) => {
				const entry = object(input);
				return {
					id: uuid(entry.id),
					label: string(entry.label),
					currency: nullable(entry.currency, currency),
					isDefault: flag(entry.isDefault),
				};
			},
			1000,
		),
	};
}
