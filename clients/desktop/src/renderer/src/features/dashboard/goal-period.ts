import type { PortfolioGoal } from '../../../../shared/dashboard';
import { money, percent } from './format';

export const labels: Record<PortfolioGoal['type'], string> = {
	total_invested_amount: 'Investovaná částka',
	total_income: 'Příjem z práce',
	total_dividend_amount: 'Příjem z dividend (čistý)',
	monthly_income: 'Měsíční příjem z práce',
	portfolio_value: 'Celková hodnota portfolia',
	annual_performance: 'Roční výkonnost portfolia (TWR)',
	own_contributions: 'Vlastní investice za období (odhad)',
	average_monthly_dividend: 'Průměrný měsíční příjem z dividend',
};

export function goalValue(
	goal: PortfolioGoal,
	value: number,
	difference = false,
) {
	if (goal.unit !== 'percent') return money(value, goal.currency);
	return difference
		? value.toLocaleString('cs-CZ', { maximumFractionDigits: 2 }) + ' p. b.'
		: percent(value, false);
}

export const repetition = {
	weekly: 'Týdenní cíl',
	monthly: 'Měsíční cíl',
	quarterly: 'Čtvrtletní cíl',
	yearly: 'Roční cíl',
};

export function goalPeriod(
	goal: PortfolioGoal,
): 'yearly' | 'monthly' | 'other' {
	if (goal.repeatable === 'monthly') return 'monthly';
	if (goal.repeatable === 'yearly') return 'yearly';
	if (goal.repeatable === 'quarterly') return 'other';
	if (goal.repeatable === 'weekly') return 'other';
	const sameYear = goal.startDate.slice(0, 4) === goal.endDate.slice(0, 4);
	if (
		sameYear &&
		goal.startDate.endsWith('-01-01') &&
		goal.endDate.endsWith('-12-31')
	)
		return 'yearly';
	const end = new Date(goal.endDate + 'T00:00:00Z');
	end.setUTCDate(end.getUTCDate() + 1);
	if (
		goal.startDate.slice(0, 7) === goal.endDate.slice(0, 7) &&
		goal.startDate.endsWith('-01') &&
		end.getUTCDate() === 1
	)
		return 'monthly';
	return 'other';
}
