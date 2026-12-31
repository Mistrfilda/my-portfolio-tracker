import {
	validScenario,
	type IndependenceInput,
	type IndependenceDefaults,
	type IndependenceSummary,
	type IndependenceProjection,
} from '../../shared/independence';
import {
	date,
	invalid,
	list,
	nullable,
	number,
	object,
	timestamp,
} from '../api/contracts';
import { integer } from '../dashboard/contracts';

function parameters(value: unknown): IndependenceInput {
	const data = object(value);
	return {
		currentPortfolioValueCzk: number(data.currentPortfolioValueCzk),
		targetMonthlyExpensesCzk: number(data.targetMonthlyExpensesCzk),
		monthlyContributionCzk: number(data.monthlyContributionCzk),
		annualNominalReturnPercentage: number(data.annualNominalReturnPercentage),
		annualInflationPercentage: number(data.annualInflationPercentage),
		annualCostPercentage: number(data.annualCostPercentage),
		withdrawalRatePercentage: number(data.withdrawalRatePercentage),
		birthYear: integer(data.birthYear, 1900, 9999),
		plannedLifespanAge: integer(data.plannedLifespanAge, 1, 100),
	};
}

export function scenarioInput(value: unknown) {
	const input = parameters(value);
	return validScenario(input, new Date().getFullYear()) ? input : invalid();
}

export function parseDefaults(
	value: unknown,
	saved: boolean,
): IndependenceDefaults {
	const data = object(value);
	if (saved !== (data.saved !== undefined)) return invalid();
	return {
		generatedAt: timestamp(data.generatedAt),
		defaults: parameters(data.defaults),
		saved: saved ? parameters(data.saved) : null,
		periodStart: date(data.periodStart),
		periodEnd: date(data.periodEnd),
		expenseTransactionCount: integer(
			data.expenseTransactionCount,
			0,
			Number.MAX_SAFE_INTEGER,
		),
		contributionRecordCount: integer(
			data.contributionRecordCount,
			0,
			Number.MAX_SAFE_INTEGER,
		),
		averageMonthlyInvoicedIncomeCzk: number(
			data.averageMonthlyInvoicedIncomeCzk,
		),
		invoicedIncomeRecordCount: integer(
			data.invoicedIncomeRecordCount,
			0,
			Number.MAX_SAFE_INTEGER,
		),
		missingCurrencyConversionCount: integer(
			data.missingCurrencyConversionCount,
			0,
			Number.MAX_SAFE_INTEGER,
		),
		historicalAnnualizedTotalReturnPercentage: nullable(
			data.historicalAnnualizedTotalReturnPercentage,
			number,
		),
		historicalReturnPeriodStart: nullable(
			data.historicalReturnPeriodStart,
			date,
		),
		historicalReturnPeriodEnd: nullable(data.historicalReturnPeriodEnd, date),
	};
}

function summary(value: unknown): IndependenceSummary {
	const data = object(value);
	const monthsToTarget = nullable(data.monthsToTarget, (v) =>
		integer(v, 0, 1200),
	);
	const targetDate = nullable(data.targetDate, date);
	const targetAge = nullable(data.targetAge, (v) => integer(v, 0, 101));
	const fundedPercentage = number(data.fundedPercentage);
	if (
		(monthsToTarget === null) !== (targetDate === null) ||
		(targetDate === null) !== (targetAge === null) ||
		fundedPercentage < 0 ||
		fundedPercentage > 100
	)
		return invalid();
	return {
		withdrawalRatePercentage: number(data.withdrawalRatePercentage),
		targetPortfolioValueCzk: number(data.targetPortfolioValueCzk),
		currentMonthlyWithdrawalCzk: number(data.currentMonthlyWithdrawalCzk),
		portfolioGapCzk: number(data.portfolioGapCzk),
		fundedPercentage,
		monthsToTarget,
		targetDate,
		targetAge,
	};
}

export function parseProjection(
	value: unknown,
	rate: number,
): IndependenceProjection {
	const data = object(value);
	const selected = summary(data.summary);
	const comparison = list(data.comparison, summary, 3);
	const points = list(
		data.points,
		(item) => {
			const point = object(item);
			return {
				date: date(point.date),
				portfolioValueCzk: number(point.portfolioValueCzk),
			};
		},
		1201,
	);
	if (
		selected.withdrawalRatePercentage !== rate ||
		comparison.length !== 3 ||
		comparison.some(
			(row, i) => row.withdrawalRatePercentage !== [3, 3.5, 4][i],
		) ||
		!points.length ||
		(selected.monthsToTarget !== null &&
			points.length !== selected.monthsToTarget + 1)
	)
		return invalid();
	return {
		generatedAt: timestamp(data.generatedAt),
		summary: selected,
		comparison,
		netRealAnnualReturnPercentage: number(data.netRealAnnualReturnPercentage),
		effectiveMonthlyReturnPercentage: number(
			data.effectiveMonthlyReturnPercentage,
		),
		points,
	};
}
