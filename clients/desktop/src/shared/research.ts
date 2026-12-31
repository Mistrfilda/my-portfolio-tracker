import type { CompanyDividend, Currency, StockReference } from './dashboard';

export interface ResearchQuote {
	stock: StockReference;
	exchange: string;
	currency: Currency;
	price: number | null;
	pricedAt: string | null;
}

export interface WatchlistEntry extends StockReference {
	target: number | null;
	currency: Currency | null;
	quotes: ResearchQuote[];
}

export interface StockWatchlist {
	generatedAt: string;
	items: WatchlistEntry[];
	catalog: ResearchQuote[];
}

export interface Estimate {
	price: number;
	currency: Currency;
}

export interface Valuation {
	quote: ResearchQuote;
	mean?: Estimate | null;
	consensus: Estimate | null;
	analysts: Estimate | null;
	ai: Estimate | null;
	validModels: number;
	totalModels: number;
	fairPrice: number | null;
	marginPercent: number | null;
	status: 'undervalued' | 'fair' | 'overvalued' | 'unknown';
	confidence: string;
	dividendScore: number;
	dividendStatus: string;
}

export interface StockValuations {
	generatedAt: string;
	items: Valuation[];
}

export interface ValuationModel {
	label: string;
	purpose: 'price' | 'reference' | 'diagnostic';
	availability:
		'available' | 'not_applicable' | 'missing_data' | 'invalid_data';
	reason: string | null;
	description: string | null;
	price: Estimate | null;
	value: number | null;
	unit: string;
}

export interface StockAnalysis {
	createdAt: string;
	processedAt: string | null;
	source: string | null;
	action:
		| 'hold'
		| 'consider_selling'
		| 'add_more'
		| 'watch_closely'
		| 'consider_buying'
		| 'wait'
		| 'not_interesting'
		| null;
	confidence: 'low' | 'medium' | 'high' | null;
	currency: Currency | null;
	fairPrice: number | null;
	low: number | null;
	high: number | null;
	assessment:
		'undervalued' | 'fairly_valued' | 'overvalued' | 'uncertain' | null;
	marginOfSafetyPercent: number | null;
	snapshotPrice: Estimate | null;
	dividendYieldPercent: number | null;
	dividendStatus:
		'not_paid' | 'stable' | 'growing' | 'at_risk' | 'unknown' | null;
	sections: { label: string; text: string }[];
}

export interface ResearchPurchase {
	date: string;
	price: number;
	pieces: number;
}

export interface StockResearch {
	purchases?: ResearchPurchase[];
	netDividends?: number | null;
	generatedAt: string;
	valuation: Valuation;
	industry: string | null;
	isin: string | null;
	pieces: number;
	history: { date: string; price: number }[];
	dividends: CompanyDividend[];
	importedAt: string | null;
	valuationNotes: string[];
	dividendNotes: string[];
	models: ValuationModel[];
	analyses: StockAnalysis[];
}
