import type { PortfolioGoal } from '../../../../shared/dashboard';
import { date, money } from './format';
import { goalPeriod } from './goal-period';

type Period = ReturnType<typeof goalPeriod>;
const periods = {
	monthly: { title: 'Měsíční cíle', remaining: 'Do konce měsíce' },
	yearly: { title: 'Roční cíle', remaining: 'Do konce roku' },
	other: { title: 'Další cíle portfolia', remaining: 'Do konce období' },
};

const order: PortfolioGoal['type'][] = [
	'annual_performance',
	'portfolio_value',
	'total_invested_amount',
	'total_dividend_amount',
	'average_monthly_dividend',
	'total_income',
	'monthly_income',
	'own_contributions',
];

const fullMonth = new Intl.DateTimeFormat('cs-CZ', {
	month: 'long',
	year: 'numeric',
	timeZone: 'UTC',
});
const decimal = new Intl.NumberFormat('cs-CZ', {
	minimumFractionDigits: 2,
	maximumFractionDigits: 2,
});

export function cardValue(
	goal: PortfolioGoal,
	value: number,
	difference = false,
) {
	if (goal.unit !== 'percent') return money(value, goal.currency);
	return decimal.format(value) + (difference ? ' p. b.' : ' %');
}

function periodLabel(period: Period, goal: PortfolioGoal) {
	if (period === 'yearly') return goal.startDate.slice(0, 4);
	if (period === 'monthly') {
		const label = fullMonth.format(Date.parse(goal.startDate));
		return label.charAt(0).toUpperCase() + label.slice(1);
	}
	return date(goal.startDate) + ' – ' + date(goal.endDate);
}

function timing(goal: PortfolioGoal, period: Period, today?: string) {
	// API dates are inclusive calendar days. Use UTC for date-only differences across DST.
	const start = Date.parse(goal.startDate);
	const days = (Date.parse(goal.endDate) - start) / 86_400_000 + 1;
	let elapsedPercent = goal.pace?.elapsedPercent;
	if (elapsedPercent === undefined) {
		if (!today) return null;
		const elapsed = (Date.parse(today) - start) / 86_400_000 + 1;
		elapsedPercent = Math.max(0, Math.min(100, (100 * elapsed) / days));
	}
	const elapsedDays = Math.round((days * elapsedPercent) / 100);
	const left = days - elapsedDays;
	const unit = left === 1 ? 'den' : left >= 2 && left <= 4 ? 'dny' : 'dní';
	return {
		days,
		elapsedDays,
		elapsedPercent,
		remaining: left + ' ' + unit,
		ticks: period === 'yearly' ? 12 : Math.min(31, days),
	};
}

export interface GoalGroup {
	key: string;
	title: string;
	remaining: string;
	periodLabel: string;
	goals: PortfolioGoal[];
	time: ReturnType<typeof timing>;
}

export function groupGoals(goals: PortfolioGoal[], today?: string) {
	const byPeriod = {
		monthly: new Map<string, GoalGroup>(),
		yearly: new Map<string, GoalGroup>(),
		other: new Map<string, GoalGroup>(),
	};
	for (const goal of goals) {
		const period = goalPeriod(goal);
		const byDate = byPeriod[period];
		const key = [period, goal.startDate, goal.endDate].join('-');
		let group = byDate.get(key);
		if (!group) {
			group = {
				key,
				...periods[period],
				periodLabel: periodLabel(period, goal),
				goals: [],
				time: timing(goal, period, today),
			};
			byDate.set(key, group);
		}
		group.goals.push(goal);
	}
	const groups = Object.values(byPeriod).flatMap((byDate) => [
		...byDate.values(),
	]);
	for (const group of groups) {
		group.goals.sort((a, b) => order.indexOf(a.type) - order.indexOf(b.type));
	}
	return groups;
}

export function completedCount(goals: PortfolioGoal[]) {
	const count = goals.filter((goal) => goal.completionPercent >= 100).length;
	return (
		count +
		([2, 3, 4, 6, 7].includes(goals.length) ? ' ze ' : ' z ') +
		goals.length
	);
}
