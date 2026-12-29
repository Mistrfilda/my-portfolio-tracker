import type { Currency, PortfolioAmounts, PortfolioGoal } from './dashboard';
import type { ExchangeRatesMode } from './reports';

export interface AssetReport<T> {
	generatedAt: string;
	currency: 'CZK';
	total: PortfolioAmounts;
	items: T[];
}

interface CryptoReference {
	id: string;
	name: string;
	ticker: string;
	currency: Currency;
}

interface BrokerAmount {
	amount: number;
	currency: Currency;
}

interface CryptoPurchase {
	id: string;
	orderDate: string;
	pieces: number;
	purchasePrice: number;
	brokerCost: BrokerAmount;
}

export interface CryptoHolding {
	asset: CryptoReference;
	pieces: number;
	price: number | null;
	pricedAt: string | null;
	amounts: PortfolioAmounts;
	currentValueCzk: number;
	positions: CryptoPurchase[];
	history: { date: string; price: number }[];
}

export interface CryptoSale {
	asset: CryptoReference;
	purchase: CryptoPurchase;
	saleDate: string;
	salePrice: number;
	brokerProceeds: BrokerAmount;
	amountsCzk: PortfolioAmounts;
}

export type CryptoPortfolio = AssetReport<CryptoHolding>;
export interface ClosedCryptoPortfolio extends AssetReport<CryptoSale> {
	rates: ExchangeRatesMode;
}

export interface PortuPosition {
	id: string;
	name: string;
	currency: Currency;
	startDate: string;
	startInvestment: number;
	monthlyIncrease: number;
	amounts: PortfolioAmounts;
	history: { date: string; currentValue: number; investedAmount: number }[];
}

export type PortuPortfolio = AssetReport<PortuPosition>;

interface GoalResults {
	closed: number;
	successful: number;
	active: number;
	activeAboveTarget: number;
	successRate: number | null;
}

export interface GoalProgress {
	goal: PortfolioGoal;
	status: 'active' | 'closed' | 'planned';
	finalValue: number | null;
	history: { date: string; value: number; plannedValue?: number }[];
}

export interface GoalOverview {
	generatedAt: string;
	year: number;
	years: number[];
	results: GoalResults;
	annualResults: GoalResults;
	monthly: {
		name: string;
		longestStreak: number;
		results: GoalResults;
		months: string[][];
	}[];
	items: GoalProgress[];
}
