import type { StockHolding } from '../../../../shared/stocks';

// Match DividendYieldHeatmap on the web. Both yield columns share one scale,
// even when one column is hidden or the table is filtered.
export function yieldHeatmap(items: StockHolding[]) {
	const frequencies = new Map<number, number>();
	const points = (value: number | null) => Math.round((value ?? 0) * 100);
	let total = 0;
	for (const { dividends } of items) {
		for (const value of [
			dividends.yieldOnPricePercent,
			dividends.yieldOnCostPercent,
		]) {
			const key = points(value);
			if (key <= 0) continue;
			frequencies.set(key, (frequencies.get(key) ?? 0) + 1);
			total++;
		}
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
