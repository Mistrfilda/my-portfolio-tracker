import type { StockAnalysis } from './research';

export const analysisTypes = [
	'all',
	'portfolio',
	'watchlist',
	'market',
	'daily_brief',
	'single_stock',
] as const;

export type AnalysisType = (typeof analysisTypes)[number];

export interface AnalysisHeader {
	summary?: string | null;
	id: string;
	scope: string;
	createdAt: string;
	processedAt: string | null;
	source: string | null;
}

export interface AnalysisPage {
	generatedAt: string;
	page: number;
	hasMore: boolean;
	items: AnalysisHeader[];
}

export interface AnalysisCompany {
	summary?: string;
	id: string;
	name: string | null;
	ticker: string | null;
	type: 'portfolio' | 'watchlist' | 'simple_watchlist' | 'single_stock';
	analysis: StockAnalysis;
}

export interface AnalysisDetail {
	generatedAt: string;
	run: AnalysisHeader;
	sections: StockAnalysis['sections'];
	companies: AnalysisCompany[];
}
