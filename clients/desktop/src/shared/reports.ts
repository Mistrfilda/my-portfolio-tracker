import type {
	PortfolioStatistics,
	PeriodReportPage,
	PeriodReport,
} from './statistics';
import type { AnalysisDetail, AnalysisPage, AnalysisType } from './analyses';
import type { InvestmentPlan, InvestmentPlanPage } from './plans';
import type {
	ClosedCryptoPortfolio,
	CryptoPortfolio,
	GoalOverview,
	PortuPortfolio,
} from './assets';
import type {
	Currency,
	DashboardResult,
	PortfolioDividend,
	StockReference,
} from './dashboard';
import type {
	StockWatchlist,
	StockValuations,
	StockResearch,
} from './research';

export const REPORT_CHANNELS = {
	statistics: 'reports:statistics',
	periodReports: 'reports:period-reports',
	periodReport: 'reports:period-report',
	aiAnalyses: 'reports:ai-analyses',
	aiAnalysis: 'reports:ai-analysis',
	investmentPlans: 'reports:investment-plans',
	investmentPlan: 'reports:investment-plan',
	crypto: 'reports:crypto',
	cryptoClosed: 'reports:crypto-closed',
	portu: 'reports:portu',
	goalOverview: 'reports:goal-overview',
	closed: 'reports:closed',
	dividends: 'reports:dividends',
	watchlist: 'reports:watchlist',
	valuations: 'reports:valuations',
	research: 'reports:research',
} as const;

export type ExchangeRatesMode = 'closing' | 'historical';
export type DividendBasis = 'exDate' | 'paymentDate';

export interface ClosedAmounts {
	cost: number;
	proceeds: number;
	gain: number;
	dividends: number;
	result: number;
	returnPercent: number | null;
}

export interface StockSale {
	id: string;
	purchaseDate: string;
	saleDate: string;
	holdingDays: number;
	pieces: number;
	purchasePrice: number;
	salePrice: number;
	broker: string | null;
	brokerCurrency: Currency;
	brokerCost: number;
	brokerProceeds: number;
	costCzk: number;
	proceedsCzk: number;
	gainCzk: number;
}

export interface ClosedHolding {
	stock: StockReference;
	currency: Currency;
	pieces: number;
	lastSale: string;
	totals: ClosedAmounts;
	sales: StockSale[];
}

export interface ClosedPortfolio {
	generatedAt: string;
	year: number | null;
	rates: ExchangeRatesMode;
	totals: ClosedAmounts;
	yearlyGains: { year: number; gain: number }[];
	items: ClosedHolding[];
}

export interface DividendMonth {
	paid: number;
	expected: number;
	items: {
		name: string;
		date: string | null;
		amount: number;
		expected: boolean;
	}[];
}

export interface DividendRecord extends PortfolioDividend {
	type: 'regular' | 'special';
	piecesHeldAtExDate: number;
}

export interface DividendCalendar {
	generatedAt: string;
	year: number;
	basis: DividendBasis;
	hasForecast: boolean;
	paid: number;
	expected: number;
	previous: number;
	growthPercent: number | null;
	missingRate: number;
	unknownDate: number;
	months: DividendMonth[];
	records: DividendRecord[];
}

export interface ReportsBridge {
	statistics: () => Promise<DashboardResult<PortfolioStatistics>>;
	periodReports: (page: number) => Promise<DashboardResult<PeriodReportPage>>;
	periodReport: (id: string) => Promise<DashboardResult<PeriodReport>>;
	aiAnalyses: (
		page: number,
		type: AnalysisType,
	) => Promise<DashboardResult<AnalysisPage>>;
	aiAnalysis: (id: string) => Promise<DashboardResult<AnalysisDetail>>;
	investmentPlans: (
		page: number,
	) => Promise<DashboardResult<InvestmentPlanPage>>;
	investmentPlan: (id: string) => Promise<DashboardResult<InvestmentPlan>>;
	crypto: () => Promise<DashboardResult<CryptoPortfolio>>;
	cryptoClosed: (
		rates: ExchangeRatesMode,
	) => Promise<DashboardResult<ClosedCryptoPortfolio>>;
	portu: () => Promise<DashboardResult<PortuPortfolio>>;
	goalOverview: (year: number | null) => Promise<DashboardResult<GoalOverview>>;
	watchlist: () => Promise<DashboardResult<StockWatchlist>>;
	valuations: () => Promise<DashboardResult<StockValuations>>;
	research: (id: string) => Promise<DashboardResult<StockResearch>>;
	closed: (
		year: number | null,
		rates: ExchangeRatesMode,
	) => Promise<DashboardResult<ClosedPortfolio>>;
	dividends: (
		year: number | null,
		basis: DividendBasis,
	) => Promise<DashboardResult<DividendCalendar>>;
}
