import { expect, it } from 'vitest';
import {
	duration,
	incomeTargets,
	remainingMinutes,
} from '../../src/renderer/src/features/finance/income-math';

it('keeps a custom target and follows the next milestone once reached', () => {
	const values = [90000, 95000, 100000, 105000, 110000, 115000, 120000];
	expect(incomeTargets(96000, 110000, values)).toMatchObject({
		visible: values.slice(1, 6),
		next: 100000,
		target: 110000,
	});
	expect(incomeTargets(96000, 97500, values).target).toBe(97500);
	expect(incomeTargets(110000, 110000, values).target).toBe(115000);
	expect(incomeTargets(120000, null, values).target).toBeUndefined();
});
it('rounds up minutes and handles missing working days and rates', () => {
	expect(duration(remainingMinutes(96000, 105000, 1000, 4))).toBe('2 h 15 min');
	expect(duration(remainingMinutes(96000, 100000, 1000, 3))).toBe('1 h 20 min');
	expect(remainingMinutes(0, 1, 1000)).toBe(1);
	expect(remainingMinutes(1, 2, 0)).toBeNull();
	expect(remainingMinutes(0, 1, 2, 0)).toBeNull();
});
