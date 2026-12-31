import type { IndependenceInput } from './independence';
import type { Currency, PortfolioGoal, StockReference } from './dashboard';
import type { DividendEstimate, DividendTrend } from './insights';
import type { WatchlistEntry } from './research';

export interface OrderOptions {
	generatedAt: string;
	stocks: { stock: StockReference; currency: Currency; exchange: string }[];
	accounts: {
		id: string;
		label: string;
		currency: Currency | null;
		isDefault: boolean;
	}[];
}

interface PortuAmounts {
	currentValue: number;
	investedAmount: number;
}

export interface PortuInput extends PortuAmounts {
	positionId: string;
	date: string;
	currency: Currency;
	updatePosition: boolean;
	previous?: PortuAmounts;
}

export interface StockOrder {
	stockId: string;
	pieces: number;
	pricePerPiece: number;
	currency: Currency;
	date: string;
	brokerTotal?: { currency: Currency; amount: number };
}
export interface PurchaseInput extends StockOrder {
	accountId?: string;
}
export interface SaleInput extends StockOrder {
	positionId: string;
}

export interface GoalInput extends Pick<
	PortfolioGoal,
	'name' | 'type' | 'startDate' | 'endDate' | 'targetValue' | 'repeatable'
> {
	id: string | null;
	scenario?: IndependenceInput;
}

export function validGoalPeriod({
	type,
	repeatable,
	startDate,
	endDate,
}: Pick<GoalInput, 'type' | 'repeatable' | 'startDate' | 'endDate'>) {
	if (startDate < '1900-01-01' || endDate > '9999-12-31' || endDate < startDate)
		return false;
	if (type === 'annual_performance')
		return (
			startDate.endsWith('-01-01') &&
			endDate === startDate.slice(0, 4) + '-12-31' &&
			(repeatable === null || repeatable === 'yearly')
		);
	return (
		type !== 'monthly_income' ||
		(repeatable !== 'quarterly' && repeatable !== 'yearly')
	);
}

export interface WatchlistInput extends Omit<WatchlistEntry, 'id' | 'quotes'> {
	id: string | null;
}

export interface ScenarioInput {
	id: string | null;
	year: number;
	trendCode: DividendTrend;
}

export interface EstimateInput extends DividendEstimate {
	scenarioId: string;
}

export const WRITE_CHANNELS = {
	portu: 'portfolio:portu-value',
	purchase: 'portfolio:purchase',
	sale: 'portfolio:sale',
	saveGoal: 'portfolio:goal-save',
	saveWatchlist: 'portfolio:watchlist-save',
	removeWatchlist: 'portfolio:watchlist-remove',
	saveScenario: 'portfolio:scenario-save',
	setDefaultScenario: 'portfolio:scenario-default',
	recalculateScenario: 'portfolio:scenario-recalculate',
	recalculateAll: 'portfolio:scenarios-recalculate',
	saveEstimate: 'portfolio:estimate-save',
} as const;

export type WriteIssue =
	| 'invalid'
	| 'session'
	| 'permissions'
	| 'conflict'
	| 'duplicate'
	| 'unknown'
	| 'busy';
export interface PlanningReceipt {
	id: string | null;
	queued: boolean | null;
}
export type WriteResult<T = { positionId: string }> =
	(T & { issue: null }) | { positionId: null; issue: WriteIssue };
export type PlanningResult = WriteResult<PlanningReceipt>;

export interface PortfolioBridge {
	portu: (input: PortuInput) => Promise<WriteResult>;
	purchase: (input: PurchaseInput) => Promise<WriteResult>;
	sale: (input: SaleInput) => Promise<WriteResult>;
	saveGoal: (input: GoalInput) => Promise<PlanningResult>;
	saveWatchlist: (input: WatchlistInput) => Promise<PlanningResult>;
	removeWatchlist: (id: string) => Promise<PlanningResult>;
	saveScenario: (input: ScenarioInput) => Promise<PlanningResult>;
	setDefaultScenario: (id: string) => Promise<PlanningResult>;
	recalculateScenario: (id: string) => Promise<PlanningResult>;
	recalculateAll: () => Promise<PlanningResult>;
	saveEstimate: (input: EstimateInput) => Promise<PlanningResult>;
}
