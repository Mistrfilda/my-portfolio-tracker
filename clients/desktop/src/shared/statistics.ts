import type { Currency, HistoryRange } from './dashboard';

export interface PeriodMetrics {
	investedAtStart: number;
	investedAtEnd: number;
	valueAtStart: number;
	valueAtEnd: number;
	periodProfit: number;
	realizedProfit: number;
	netDividends: number;
	totalProfit: number;
	timeWeightedReturnPercent: number;
	annualizedTimeWeightedReturnPercent: number | null;
	moneyWeightedReturnPercent: number | null;
	xirrPercent: number | null;
}

interface Period {
	from: string;
	to: string;
	summary: PeriodMetrics;
}

export interface StatisticPeriod extends Period {
	year: number;
	month: number | null;
}

export interface PortfolioStatistics {
	generatedAt: string;
	currency: 'CZK';
	items: StatisticPeriod[];
}

export interface PeriodReportHeader {
	id: string;
	status: 'queued' | 'processing' | 'completed' | 'failed';
	requestedFrom: string;
	requestedTo: string;
	createdAt: string;
}

export interface PeriodReportPage {
	generatedAt: string;
	page: number;
	hasMore: boolean;
	items: PeriodReportHeader[];
}

export interface PeriodAsset {
	name: string;
	ticker: string | null;
	kind: 'stock' | 'crypto' | 'portu';
	priceChangePercent: number | null;
	valueAtStart: number | null;
	valueAtEnd: number | null;
	purchases: number;
	sales: number;
	netDividends: number;
	contribution: number | null;
	warnings: string[];
}

export interface PeriodDividend {
	name: string;
	ticker: string;
	exDate: string;
	paymentDate: string | null;
	pieces: number;
	currency: Currency;
	grossAmount: number;
	netAmount: number;
	netAmountCzk: number | null;
}

export interface PeriodReport extends Period {
	generatedAt: string;
	currency: 'CZK';
	report: PeriodReportHeader;
	finishedAt: string;
	partial: boolean;
	warnings: string[];
	history: HistoryRange['points'];
	assets: PeriodAsset[];
	dividends: {
		gross: number;
		tax: number;
		net: number;
		items: PeriodDividend[];
	};
}
