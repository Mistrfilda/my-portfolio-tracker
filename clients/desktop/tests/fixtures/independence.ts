import type {
	IndependenceDefaults,
	IndependenceProjection,
} from '../../src/shared/independence';

const generatedAt = '2026-06-15T12:00:00+02:00';
const birthYear = 2000;

export const defaults: IndependenceDefaults = {
	generatedAt,
	defaults: {
		currentPortfolioValueCzk: 1000000,
		targetMonthlyExpensesCzk: 10000,
		monthlyContributionCzk: 50000,
		annualNominalReturnPercentage: 0,
		annualInflationPercentage: 0,
		annualCostPercentage: 0,
		withdrawalRatePercentage: 4,
		birthYear,
		plannedLifespanAge: 80,
	},
	saved: null,
	periodStart: '2025-06-01',
	periodEnd: '2026-05-31',
	expenseTransactionCount: 123,
	contributionRecordCount: 12,
	averageMonthlyInvoicedIncomeCzk: 105000,
	invoicedIncomeRecordCount: 12,
	missingCurrencyConversionCount: 1,
	historicalAnnualizedTotalReturnPercentage: null,
	historicalReturnPeriodStart: null,
	historicalReturnPeriodEnd: null,
};

export const projection: IndependenceProjection = {
	generatedAt,
	summary: {
		withdrawalRatePercentage: 4,
		targetPortfolioValueCzk: 3000000,
		currentMonthlyWithdrawalCzk: 3333.33,
		portfolioGapCzk: 2000000,
		fundedPercentage: 33.33,
		monthsToTarget: 40,
		targetDate: '2029-10-15',
		targetAge: 2029 - birthYear,
	},
	comparison: [3, 3.5, 4].map((rate) => {
		const target = 12000000 / rate;
		const months = Math.ceil((target - 1000000) / 50000);
		const date = new Date(Date.UTC(2026, 5 + months, 15));
		return {
			withdrawalRatePercentage: rate,
			targetPortfolioValueCzk: target,
			currentMonthlyWithdrawalCzk: (1000000 * rate) / 1200,
			portfolioGapCzk: target - 1000000,
			fundedPercentage: 100000000 / target,
			monthsToTarget: months,
			targetDate: date.toISOString().slice(0, 10),
			targetAge: date.getUTCFullYear() - birthYear,
		};
	}),
	netRealAnnualReturnPercentage: 0,
	effectiveMonthlyReturnPercentage: 0,
	points: Array.from({ length: 41 }, (_, i) => ({
		date: new Date(Date.UTC(2026, 5 + i, 15)).toISOString().slice(0, 10),
		portfolioValueCzk: 1000000 + i * 50000,
	})),
};
