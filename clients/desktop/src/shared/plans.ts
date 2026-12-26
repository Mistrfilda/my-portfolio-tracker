import type { Currency } from './dashboard';

export type Deployment = 'invest_all' | 'invest_part' | 'hold_cash';

interface Budget {
	id: string;
	createdAt: string;
	requestedAmount: { amount: number; currency: Currency };
	budgetCzk: number;
	tickers: string[];
}

interface CompletedPlan extends Budget {
	processedAt: string;
	deployment: Deployment;
}

export type InvestmentPlanHeader =
	CompletedPlan | (Budget & { processedAt: null; deployment: null });

export interface InvestmentPlanPage {
	generatedAt: string;
	page: number;
	hasMore: boolean;
	items: InvestmentPlanHeader[];
}

interface Company {
	stockAssetName: string;
	stockAssetTicker: string;
	source: 'portfolio' | 'watchlist' | 'new';
}

export interface Allocation extends Company {
	stockAssetId: string | null;
	exchange: string | null;
	currency: Currency;
	allocationAmountCzk: number;
	allocationPercentOfBudget: number;
	beforePortfolioPercent: number;
	projectedPortfolioPercent: number;
	estimatedWholeShares: number | null;
	priceUsed: number | null;
	maxBuyPrice: number | null;
	dataQuality: { status: 'sufficient' | 'limited'; issues: string[] };
	investmentThesis: string;
	whyNow: string;
	dividendSafety: {
		status: 'strong' | 'acceptable';
		dividendYieldPercent: number | null;
		earningsPayoutRatioPercent: number | null;
		cashFlowPayoutRatioPercent: number | null;
		dividendHistory: string;
		debtAssessment: string;
		sectorAppropriateCoverage: string;
		summary: string;
	};
	valuation: {
		assessment: 'undervalued' | 'fairly_valued' | 'overvalued' | 'uncertain';
		fairValueLow: number | null;
		fairValueBase: number | null;
		fairValueHigh: number | null;
		currency: Currency | null;
		method: string | null;
		summary: string;
	};
	keyRisks: string[];
}

export interface InvestmentPlan {
	generatedAt: string;
	plan: CompletedPlan;
	analysisAsOf: string;
	referenceAnalysisProcessedAt: string | null;
	processingSource: 'manual' | 'gemini' | 'codex';
	portfolioValueCzk: number;
	requestedAmountToPortfolioPercent: number;
	requestedAmountToProjectedPortfolioPercent: number;
	projectedStockPortfolioValueCzk: number;
	decision: {
		confidence: 'low' | 'medium' | 'high';
		summary: string;
		deployAmountCzk: number;
		deployedPercentOfBudget: number;
		cashReserveCzk: number;
		stagingPlan: string | null;
	};
	allocations: Allocation[];
	portfolioImpact: {
		summary: string;
		diversificationAssessment: 'improves' | 'neutral' | 'worsens';
		concentrationRisksAfter: string[];
	};
	keyRisks: string[];
	alternatives: (Company & {
		reasonRejected: string;
		watchCondition: string;
	})[];
}
