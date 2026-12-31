// Selected numeric contracts from doc/openapi.yaml. Amounts are never formatted by main.
export const DASHBOARD_CHANNEL = 'dashboard:get';
export type Currency = 'CZK' | 'USD' | 'EUR' | 'GBP' | 'PLN' | 'NOK';

export interface PortfolioAmounts {
	investedAmount: number;
	currentValue: number;
	profit: number;
	profitPercent: number;
}

export interface DividendYear {
	year: number;
	grossAmount: number;
	netAmount: number;
}

export interface StockReference {
	id: string;
	name: string;
	ticker: string;
}

export interface StockMover {
	stock: StockReference;
	changePercent: number;
}

interface DownloadTimes {
	latest: string | null;
	oldest: string | null;
	missing: number;
}

export interface DashboardSummary {
	weeklyMovers?: { best: StockMover[]; worst: StockMover[] };
	monthlyMovers?: { best: StockMover[]; worst: StockMover[] };
	priceDownloads?: {
		stocks: DownloadTimes;
		crypto: DownloadTimes;
		portu: string | null;
	};
	generatedAt: string;
	currency: 'CZK';
	total: PortfolioAmounts;
	stocks: {
		amounts: PortfolioAmounts;
		closedPositionsProfitIncludingDividends: number;
		byTradingCurrency: { currency: Currency; currentValue: number }[];
	};
	crypto: PortfolioAmounts;
	portu: PortfolioAmounts;
	dividends: {
		byYear: DividendYear[];
		remainingForecast: DividendYear | null;
	};
	performance: {
		from: string | null;
		to: string | null;
		timeWeightedReturnPercent: number;
		annualizedTimeWeightedReturnPercent: number | null;
		moneyWeightedReturnPercent: number | null;
		xirrPercent: number | null;
	} | null;
	stockMovers: { best: StockMover[]; worst: StockMover[] };
}

export interface PortfolioDividend {
	id: string;
	stock: StockReference;
	exDate: string;
	paymentDate: string | null;
	currency: Currency;
	grossAmount: number;
	netAmount: number;
	reinvested: boolean;
}

export interface CompanyDividend {
	id: string;
	stock: StockReference;
	exDate: string;
	paymentDate: string | null;
	currency: Currency;
	grossAmountPerShare: number;
	netAmountPerShare: number;
}

export interface HistoryRange {
	label: '1T' | '1M' | '6M' | '1R' | '3R' | 'Vše';
	timeWeightedReturnPercent: number | null;
	points: { date: string; currentValue: number; investedAmount: number }[];
}

export interface PerformancePeriod {
	year: number;
	month: number | null;
	currentValue: number;
	investedAmount: number;
	profitIncludingIncome: number;
	realizedProfit: number;
	netDividends: number;
	timeWeightedReturnPercent: number;
}

export interface DashboardHistory {
	yearReturnPercent: number | null;
	monthReturnPercent: number | null;
	ranges: HistoryRange[];
	periods: PerformancePeriod[];
}

export interface ExchangeRate {
	fromCurrency: Currency;
	toCurrency: Currency;
	rate: number;
	forDate: string;
	updatedAt: string;
	source: 'CNB' | 'ECB';
}

export const goalTypes = [
	'total_invested_amount',
	'total_income',
	'total_dividend_amount',
	'monthly_income',
	'portfolio_value',
	'annual_performance',
	'own_contributions',
	'average_monthly_dividend',
] as const;
export const goalRepetitions = [
	'monthly',
	'weekly',
	'quarterly',
	'yearly',
] as const;

export interface PortfolioGoal {
	id: string;
	name: string | null;
	unit: 'currency' | 'percent';
	pace: {
		elapsedPercent: number;
		plannedValue: number;
		requiredMonthly: number | null;
		projectedValue: number | null;
	} | null;
	type: (typeof goalTypes)[number];
	hasScenario?: boolean;
	currency: Currency;
	startDate: string;
	endDate: string;
	repeatable: (typeof goalRepetitions)[number] | null;
	valueAtStart: number;
	currentValue: number;
	targetValue: number;
	completionPercent: number;
	remainingAmount: number;
	updatedAt: string;
}

export type DashboardIssue =
	| 'network'
	| 'server'
	| 'permissions'
	| 'data-unavailable'
	| 'invalid-response'
	| 'session';

export type DashboardResult<T> =
	{ data: T; issue: null } | { data: null; issue: DashboardIssue };

export interface DashboardSnapshot {
	summary: DashboardResult<DashboardSummary>;
	history: DashboardResult<DashboardHistory>;
	dividends: DashboardResult<PortfolioDividend[]>;
	lastYear: DashboardResult<CompanyDividend[]>;
	rates: DashboardResult<ExchangeRate[]>;
	goals: DashboardResult<PortfolioGoal[]>;
}

export interface DashboardBridge {
	get: () => Promise<DashboardSnapshot>;
}
