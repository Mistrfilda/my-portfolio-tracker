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
