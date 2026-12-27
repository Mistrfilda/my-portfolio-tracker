import type { CompanyDividend, Currency, StockReference } from './dashboard';

export interface AnnouncementQuery {
	page: number;
	search: string;
	filter: 'all' | 'held';
	sort: 'exDate' | 'paymentDate' | 'stock';
}

export interface AnnouncementPage {
	generatedAt: string;
	page: number;
	hasMore: boolean;
	items: (CompanyDividend & {
		declarationDate: string | null;
		type: 'regular' | 'special';
		taxPercent: number | null;
	})[];
}

export const dividendTrends = [
	'neutral',
	'optimistic_15',
	'optimistic_30',
	'pessimistic_15',
	'pessimistic_30',
] as const;
export type DividendTrend = (typeof dividendTrends)[number];

export interface DividendScenario {
	id: string;
	year: number;
	trend: string;
	trendCode: DividendTrend;
	state: 'pending' | 'recalculating' | 'recalculating_in_progress' | 'finished';
	isDefault: boolean;
	calculatedAt: string | null;
}

export interface DividendScenarios {
	generatedAt: string;
	items: DividendScenario[];
}

export interface ForecastAmount {
	net: number;
	gross: number;
}
export interface ForecastTotals {
	currency: Currency;
	received: ForecastAmount;
	remaining: ForecastAmount;
	annual: ForecastAmount;
}

export interface DividendEstimate {
	recordId: string;
	customNet: number | null;
	customGross: number | null;
	special: number | null;
	specialGross: number | null;
}

export interface ForecastStock extends DividendEstimate {
	stock: StockReference;
	pieces: number;
	usualMonths: number[];
	receivedMonths: number[];
	receivedPerShare: ForecastAmount;
	remainingPerShare: ForecastAmount;
	annualPerShare: ForecastAmount;
	totals: ForecastTotals;
}

export interface ForecastDetail {
	generatedAt: string;
	scenario: DividendScenario;
	totalCzk: ForecastTotals;
	byCurrency: ForecastTotals[];
	months: {
		month: number;
		totalCzk: ForecastAmount | null;
		items: {
			stock: StockReference;
			currency: Currency;
			confirmed: boolean;
			amount: ForecastAmount;
		}[];
	}[];
	records: ForecastStock[];
}

export interface FundamentalColumn {
	key: string;
	group: string;
	label: string;
	kind: 'amount' | 'percentage' | 'float' | 'text';
}

export interface FundamentalValue {
	key: string;
	number: number | null;
	text: string | null;
	currency: Currency | null;
	amountCzk: number | null;
}

export interface Fundamentals {
	generatedAt: string;
	columns: FundamentalColumn[];
	companies: {
		stock: StockReference;
		importedAt: string | null;
		values: FundamentalValue[];
	}[];
}
