import type {
	AnalysisDetail,
	AnalysisHeader,
	AnalysisPage,
} from '../../shared/analyses';
import { parseReportPage } from './contracts';
import type {
	Estimate,
	ResearchQuote,
	StockAnalysis,
	StockResearch,
	StockValuations,
	StockWatchlist,
	Valuation,
	ValuationModel,
} from '../../shared/research';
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
import { integer, parseCompanyDividends, stock } from '../dashboard/contracts';

export function stockId(value: unknown): string {
	return uuid(value);
}

function text(value: unknown): string {
	return typeof value === 'string' && value.length <= 65536 ? value : invalid();
}

function quote(value: unknown): ResearchQuote {
	const data = object(value);
	const company = stock(data.stock);
	stockId(company.id);
	const price = nullable(data.price, number);
	const pricedAt = nullable(data.pricedAt, timestamp);
	if (price !== null && (price <= 0 || !pricedAt)) return invalid();
	return {
		stock: company,
		exchange: string(data.exchange),
		currency: currency(data.currency),
		price,
		pricedAt,
	};
}

export function parseWatchlist(value: unknown): StockWatchlist {
	const data = object(value);
	const items = list(
		data.items,
		(raw) => {
			const entry = object(raw);
			const targetCurrency = nullable(entry.currency, currency);
			const quotes = list(entry.quotes, quote, 100);
			if (
				quotes.some(
					(q) =>
						q.price === null ||
						(targetCurrency !== null && targetCurrency !== q.currency),
				)
			)
				return invalid();
			return {
				id: stockId(entry.id),
				name: string(entry.name),
				ticker: string(entry.ticker),
				target: nullable(entry.target, number),
				currency: targetCurrency,
				quotes,
			};
		},
		5000,
	);
	return {
		generatedAt: timestamp(data.generatedAt),
		items,
		catalog: list(data.catalog, quote, 5000),
	};
}

function estimate(value: unknown): Estimate {
	const data = object(value);
	return { currency: currency(data.currency), price: number(data.price) };
}

function valuation(value: unknown): Valuation {
	const data = object(value);
	const totalModels = integer(data.totalModels, 0, 500);
	return {
		quote: quote(data.quote),
		...(data.mean === undefined ? {} : { mean: nullable(data.mean, estimate) }),
		consensus: nullable(data.consensus, estimate),
		analysts: nullable(data.analysts, estimate),
		ai: nullable(data.ai, estimate),
		totalModels,
		validModels: integer(data.validModels, 0, totalModels),
		fairPrice: nullable(data.fairPrice, number),
		marginPercent: nullable(data.marginPercent, number),
		status: option(data.status, [
			'undervalued',
			'fair',
			'overvalued',
			'unknown',
		]),
		confidence: string(data.confidence),
		dividendScore: integer(data.dividendScore, 0, 100),
		dividendStatus: string(data.dividendStatus),
	};
}

export function parseValuations(value: unknown): StockValuations {
	const data = object(value);
	return {
		generatedAt: timestamp(data.generatedAt),
		items: list(data.items, valuation, 5000),
	};
}

function model(value: unknown): ValuationModel {
	const data = object(value);
	return {
		label: string(data.label),
		purpose: option(data.purpose, ['price', 'reference', 'diagnostic']),
		availability: option(data.availability, [
			'available',
			'not_applicable',
			'missing_data',
			'invalid_data',
		]),
		reason: nullable(data.reason, text),
		description: nullable(data.description, text),
		price: nullable(data.price, estimate),
		value: nullable(data.value, number),
		unit: string(data.unit),
	};
}

function sections(value: unknown): StockAnalysis['sections'] {
	return list(
		value,
		(v) => {
			const section = object(v);
			return { label: string(section.label), text: text(section.text) };
		},
		32,
	);
}

function analysis(value: unknown): StockAnalysis {
	const data = object(value);
	return {
		createdAt: timestamp(data.createdAt),
		processedAt: nullable(data.processedAt, timestamp),
		source: nullable(data.source, string),
		action: nullable(data.action, (v) =>
			option(v, [
				'hold',
				'consider_selling',
				'add_more',
				'watch_closely',
				'consider_buying',
				'wait',
				'not_interesting',
			]),
		),
		confidence: nullable(data.confidence, (v) =>
			option(v, ['low', 'medium', 'high']),
		),
		currency: nullable(data.currency, currency),
		fairPrice: nullable(data.fairPrice, number),
		low: nullable(data.low, number),
		high: nullable(data.high, number),
		// Servers predating the analysis metrics only send the fair value range.
		assessment: nullable(data.assessment ?? null, (v) =>
			option(v, ['undervalued', 'fairly_valued', 'overvalued', 'uncertain']),
		),
		marginOfSafetyPercent: nullable(data.marginOfSafetyPercent ?? null, number),
		snapshotPrice: nullable(data.snapshotPrice ?? null, estimate),
		dividendYieldPercent: nullable(data.dividendYieldPercent ?? null, number),
		dividendStatus: nullable(data.dividendStatus ?? null, (v) =>
			option(v, ['not_paid', 'stable', 'growing', 'at_risk', 'unknown']),
		),
		sections: sections(data.sections),
	};
}

function analysisHeader(value: unknown): AnalysisHeader {
	const data = object(value);
	return {
		id: uuid(data.id),
		scope: string(data.scope),
		...(data.summary === undefined
			? {}
			: { summary: nullable(data.summary, text) }),
		createdAt: timestamp(data.createdAt),
		processedAt: nullable(data.processedAt, timestamp),
		source: nullable(data.source, string),
	};
}

export function parseAiAnalyses(value: unknown, page: number): AnalysisPage {
	return parseReportPage(value, page, analysisHeader);
}

export function parseAiAnalysis(value: unknown, id: string): AnalysisDetail {
	const data = object(value);
	const run = analysisHeader(data.run);
	if (run.id !== id || !run.processedAt) return invalid();
	const companies = list(
		data.companies,
		(v) => {
			const item = object(v);
			const result = analysis(item.analysis);
			if (
				result.createdAt !== run.createdAt ||
				result.processedAt !== run.processedAt ||
				result.source !== run.source
			)
				return invalid();
			return {
				id: uuid(item.id),
				name: nullable(item.name, string),
				ticker: nullable(item.ticker, string),
				type: option(item.type, [
					'portfolio',
					'watchlist',
					'simple_watchlist',
					'single_stock',
				]),
				analysis: result,
				...(item.summary === undefined ? {} : { summary: text(item.summary) }),
			};
		},
		1000,
	);
	if (new Set(companies.map((item) => item.id)).size !== companies.length)
		return invalid();
	return {
		generatedAt: timestamp(data.generatedAt),
		run,
		sections: sections(data.sections),
		companies,
	};
}

export function priceHistory(input: unknown) {
	const history = list(
		input,
		(v) => {
			const point = object(v);
			return { date: date(point.date), price: number(point.price) };
		},
		500,
	);
	if (
		history.some(
			(point, i) =>
				point.price <= 0 || (i > 0 && point.date < history[i - 1]!.date),
		)
	)
		return invalid();
	return history;
}

export function parseResearch(value: unknown, id: string): StockResearch {
	const data = object(value);
	const row = valuation(data.valuation);
	const dividends = parseCompanyDividends({ items: data.dividends });
	if (
		row.quote.stock.id !== id ||
		dividends.some((item) => item.stock.id !== id)
	)
		return invalid();
	return {
		generatedAt: timestamp(data.generatedAt),
		valuation: row,
		industry: nullable(data.industry, string),
		isin: nullable(data.isin, string),
		pieces: integer(data.pieces, 0, Number.MAX_SAFE_INTEGER),
		...(data.purchases === undefined
			? {}
			: {
					purchases: list(
						data.purchases,
						(value) => {
							const lot = object(value);
							return {
								date: date(lot.date),
								pieces: integer(lot.pieces, 1, Number.MAX_SAFE_INTEGER),
								price: number(lot.price),
							};
						},
						20000,
					),
				}),
		...(data.netDividends === undefined
			? {}
			: { netDividends: nullable(data.netDividends, number) }),
		history: priceHistory(data.history),
		dividends,
		importedAt: nullable(data.importedAt, timestamp),
		valuationNotes: list(data.valuationNotes, text, 100),
		dividendNotes: list(data.dividendNotes, text, 100),
		models: list(data.models, model, 500),
		analyses: list(data.analyses, analysis, 5),
	};
}
