import { describe, expect, it } from 'vitest';
import { parseGoal } from '../../src/main/dashboard/contracts';
import {
	cardValue,
	groupGoals,
} from '../../src/renderer/src/features/dashboard/goal-groups';
import {
	goalPeriod,
	goalValue,
} from '../../src/renderer/src/features/dashboard/goal-period';
import { goals } from '../fixtures/dashboard';

describe('active dashboard cards', () => {
	it('puts monthly goals first, keeps groups with different dates separate and uses inclusive days', () => {
		const february = {
			...goals[2]!,
			startDate: '2024-02-01',
			endDate: '2024-02-29',
		};
		const custom = {
			...goals[0]!,
			startDate: '2026-03-25',
			endDate: '2026-04-04',
		};
		const result = groupGoals([...goals, february, custom], '2026-10-25');
		expect(result.map((group) => group.periodLabel)).toEqual([
			'Říjen 2026',
			'Únor 2024',
			'2026',
			'25. 3. 2026 – 4. 4. 2026',
		]);
		expect(result[0]?.time).toMatchObject({
			days: 31,
			elapsedDays: 25,
			remaining: '6 dní',
		});
		expect(result[1]?.time).toMatchObject({
			days: 29,
			elapsedDays: 29,
			remaining: '0 dní',
		});
		expect(result[2]?.goals).toHaveLength(2);
		expect(result[3]?.time?.days).toBe(11);
		expect(groupGoals([february])[0]?.time).toBeNull();
	});

	it('uses API time independently of the summary and separates annual return from progress', () => {
		const twr = parseGoal({
			...goals[0],
			type: 'annual_performance',
			unit: 'percent',
			valueAtStart: 0,
			currentValue: -0.021,
			remainingAmount: 5.021,
			targetValue: 5,
			completionPercent: -0.42,
			pace: {
				elapsedPercent: 100 / 365,
				plannedValue: 5 / 365,
				requiredMonthly: null,
				projectedValue: null,
			},
		});
		const [annual] = groupGoals([twr], '2026-01-03');
		expect(annual?.time).toMatchObject({
			days: 365,
			elapsedDays: 1,
			ticks: 12,
			remaining: '364 dní',
		});
		expect(cardValue(twr, twr.currentValue)).toBe('-0,02 %');
		expect(cardValue(twr, twr.targetValue)).toBe('5,00 %');
		expect(cardValue(twr, twr.remainingAmount, true)).toBe('5,02 p. b.');
	});
});

describe('goal periods', () => {
	it('groups a full calendar year separately from monthly recurring goals', () => {
		expect(goalPeriod(goals[0]!)).toBe('yearly');
		expect(goalPeriod(goals[2]!)).toBe('monthly');
	});
	it.each([
		['2024-02-01', '2024-02-29', 'monthly'],
		['2026-02-01', '2026-02-28', 'monthly'],
		['2026-01-01', '2026-01-31', 'monthly'],
		['2026-02-01', '2026-02-27', 'other'],
		['2026-01-01', '2027-12-31', 'other'],
		['2026-10-01', '2027-09-30', 'other'],
		['2026-10-26', '2026-11-01', 'other'],
	])(
		'classifies %s to %s as %s without inventing an annual goal',
		(startDate, endDate, period) => {
			expect(goalPeriod({ ...goals[0]!, startDate, endDate })).toBe(period);
		},
	);
	it('keeps weekly recurrence out of monthly and annual groups', () => {
		expect(goalPeriod({ ...goals[2]!, repeatable: 'weekly' })).toBe('other');
	});
	it('reads percentage points, negative TWR, names and the server plan', () => {
		const goal = parseGoal({
			...goals[0],
			type: 'annual_performance',
			name: 'Roční plán',
			unit: 'percent',
			repeatable: 'yearly',
			pace: {
				elapsedPercent: 25,
				plannedValue: 2,
				requiredMonthly: null,
				projectedValue: null,
			},
			currentValue: -2,
			targetValue: 8,
			remainingAmount: 10,
			completionPercent: -25,
		});
		expect(goal.name).toBe('Roční plán');
		expect(goal.pace?.plannedValue).toBe(2);
		expect(goalPeriod(goal)).toBe('yearly');
		expect(goalValue(goal, goal.currentValue)).toMatch(/-2\s*%/);
		expect(goalValue(goal, goal.remainingAmount, true)).toBe('10 p. b.');
	});
	it.each(['portfolio_value', 'own_contributions', 'average_monthly_dividend'])(
		'accepts a quarterly %s goal',
		(type) => {
			const goal = parseGoal({ ...goals[0], type, repeatable: 'quarterly' });
			expect(goalPeriod(goal)).toBe('other');
			expect(goal.unit).toBe('currency');
		},
	);
});
