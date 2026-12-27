import type { StockHolding } from '../../../../shared/stocks';

export const bands = [
	{ label: 'Velmi nízký', color: 'bg-warning/30 text-warning' },
	{ label: 'Nižší', color: 'bg-warning/10 text-warning' },
	{ label: 'Střední', color: 'bg-primary/15 text-primary' },
	{ label: 'Vyšší', color: 'bg-positive/15 text-positive' },
	{ label: 'Velmi vysoký', color: 'bg-positive/30 text-positive font-bold' },
];

// Match DividendYieldHeatmap on the web. Both yield columns share one scale,
// even when one column is hidden or the table is filtered.
export function yieldHeatmap(items: StockHolding[]) {
	return yieldLevels(
		items.flatMap(({ dividends }) => [
			dividends.yieldOnPricePercent,
			dividends.yieldOnCostPercent,
		]),
	);
}

export function yieldLevels(values: (number | null)[]) {
	const frequencies = new Map<number, number>();
	const points = (value: number | null) => Math.round((value ?? 0) * 100);
	let total = 0;
	for (const value of values) {
		const key = points(value);
		if (key <= 0) continue;
		frequencies.set(key, (frequencies.get(key) ?? 0) + 1);
		total++;
	}
	const levels = new Map<number, number>();
	let below = 0;
	for (const [key, count] of [...frequencies].sort(([a], [b]) => a - b)) {
		const rank = (below + count / 2) / total;
		levels.set(
			key,
			rank < 0.1
				? 0
				: rank < 1 / 3
					? 1
					: rank <= 2 / 3
						? 2
						: rank <= 0.9
							? 3
							: 4,
		);
		below += count;
	}
	return (value: number | null) => levels.get(points(value));
}
