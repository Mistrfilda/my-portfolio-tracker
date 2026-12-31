export interface IndependenceInput {
	currentPortfolioValueCzk: number;
	targetMonthlyExpensesCzk: number;
	monthlyContributionCzk: number;
	annualNominalReturnPercentage: number;
	annualInflationPercentage: number;
	annualCostPercentage: number;
	withdrawalRatePercentage: number;
	birthYear: number;
	plannedLifespanAge: number;
}

export function validScenario(input: IndependenceInput, year: number) {
	return (
		Object.values(input).every(Number.isFinite) &&
		input.currentPortfolioValueCzk >= 0 &&
		input.targetMonthlyExpensesCzk >= 0 &&
		input.monthlyContributionCzk >= 0 &&
		input.annualNominalReturnPercentage >= -100 &&
		input.annualInflationPercentage > -100 &&
		input.annualCostPercentage >= 0 &&
		input.annualCostPercentage <= 100 &&
		input.withdrawalRatePercentage > 0 &&
		input.withdrawalRatePercentage <= 100 &&
		Number.isInteger(input.birthYear) &&
		input.birthYear >= 1900 &&
		input.birthYear <= year &&
		Number.isInteger(input.plannedLifespanAge) &&
		input.plannedLifespanAge >= 1 &&
		input.plannedLifespanAge <= 100 &&
		input.birthYear + input.plannedLifespanAge >= year
	);
}

export interface IndependenceDefaults {
	generatedAt: string;
	defaults: IndependenceInput;
	saved: IndependenceInput | null;
	periodStart: string;
	periodEnd: string;
	expenseTransactionCount: number;
	contributionRecordCount: number;
	averageMonthlyInvoicedIncomeCzk: number;
	invoicedIncomeRecordCount: number;
	missingCurrencyConversionCount: number;
	historicalAnnualizedTotalReturnPercentage: number | null;
	historicalReturnPeriodStart: string | null;
	historicalReturnPeriodEnd: string | null;
}

export interface IndependenceSummary {
	withdrawalRatePercentage: number;
	targetPortfolioValueCzk: number;
	currentMonthlyWithdrawalCzk: number;
	portfolioGapCzk: number;
	fundedPercentage: number;
	monthsToTarget: number | null;
	targetDate: string | null;
	targetAge: number | null;
}

export interface IndependenceProjection {
	generatedAt: string;
	summary: IndependenceSummary;
	comparison: IndependenceSummary[];
	netRealAnnualReturnPercentage: number;
	effectiveMonthlyReturnPercentage: number;
	points: { date: string; portfolioValueCzk: number }[];
}
