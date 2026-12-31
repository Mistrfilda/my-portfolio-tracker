import type {
	AnnouncementPage,
	AnnouncementQuery,
	DividendScenarios,
	ForecastDetail,
	Fundamentals,
} from './insights';
import type { OrderOptions } from './portfolio';
import type {
	ExpenseOverview,
	WorkIncomeOverview,
	WorkReportPage,
	WorkReportDetail,
	TaxOverview,
} from './finance';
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

import type {
	IndependenceDefaults,
	IndependenceInput,
	IndependenceProjection,
} from './independence';

export const REPORT_CHANNELS = {
	announcements: 'reports:announcements',
	forecasts: 'reports:forecasts',
	forecast: 'reports:forecast',
	fundamentals: 'reports:fundamentals',
	orderOptions: 'reports:order-options',
	expenses: 'reports:expenses',
	workIncome: 'reports:work-income',
	workReports: 'reports:work-reports',
	workReport: 'reports:work-report',
	independence: 'reports:independence',
	projection: 'reports:projection',
	taxes: 'reports:taxes',
	statistics: 'reports:statistics',
	systemOverview: 'reports:system-overview',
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

export interface SystemOverview {
	generatedAt: string;
	priceTotal: number;
	priceCount: number;
	dividendTotal: number;
	dividendCount: number | null;
	valuationTotal: number;
	valuationCount: number | null;
	analystTargetCount: number | null;
	twelveDataUpdatedAt: string | null;
	pseUpdatedAt: string | null;
	puppeteerUpdatedAt: string | null;
	dividendsUpdatedAt: string | null;
	valuationsUpdatedAt: string | null;
	cnbCurrencyCount: number | null;
	ecbCurrencyCount: number | null;
	cryptoPriceCount: number | null;
	industryCount: number | null;
	monitoringEnabledAt: string | null;
	expenseTagsProcessedAt: string | null;
	phpDeployVersion: string;
	nginxDeployVersion: string;
}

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
	announcements: (
		query: AnnouncementQuery,
	) => Promise<DashboardResult<AnnouncementPage>>;
	forecasts: () => Promise<DashboardResult<DividendScenarios>>;
	forecast: (id: string) => Promise<DashboardResult<ForecastDetail>>;
	fundamentals: () => Promise<DashboardResult<Fundamentals>>;
	orderOptions: () => Promise<DashboardResult<OrderOptions>>;
	expenses: (
		year: number,
		month: number | null,
	) => Promise<DashboardResult<ExpenseOverview>>;
	workIncome: (year: number) => Promise<DashboardResult<WorkIncomeOverview>>;
	workReports: (page: number) => Promise<DashboardResult<WorkReportPage>>;
	workReport: (id: string) => Promise<DashboardResult<WorkReportDetail>>;
	independence: (
		goalId: string | null,
	) => Promise<DashboardResult<IndependenceDefaults>>;
	projection: (
		input: IndependenceInput,
	) => Promise<DashboardResult<IndependenceProjection>>;
	taxes: (year: number) => Promise<DashboardResult<TaxOverview>>;
	statistics: () => Promise<DashboardResult<PortfolioStatistics>>;
	systemOverview: () => Promise<DashboardResult<SystemOverview>>;
	periodReports: (page: number) => Promise<DashboardResult<PeriodReportPage>>;
	periodReport: (id: string) => Promise<DashboardResult<PeriodReport>>;
	aiAnalyses: (
		page: number,
		type: AnalysisType,
		search?: string,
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
