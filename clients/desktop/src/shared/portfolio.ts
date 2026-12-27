import type { Currency, StockReference } from './dashboard';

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

export const WRITE_CHANNELS = {
	portu: 'portfolio:portu-value',
	purchase: 'portfolio:purchase',
	sale: 'portfolio:sale',
} as const;

export type WriteIssue =
	'invalid' | 'session' | 'permissions' | 'conflict' | 'unknown' | 'busy';
export type WriteResult =
	{ positionId: string; issue: null } | { positionId: null; issue: WriteIssue };

export interface PortfolioBridge {
	portu: (input: PortuInput) => Promise<WriteResult>;
	purchase: (input: PurchaseInput) => Promise<WriteResult>;
	sale: (input: SaleInput) => Promise<WriteResult>;
}
