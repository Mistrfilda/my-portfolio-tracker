import { lazy, Suspense } from 'react';
import type { Currency, HistoryRange } from '../../../../shared/dashboard';
import { date, money, percent } from '../dashboard/format';
import { Empty } from '../dashboard/section';

const HistoryChart = lazy(async () => ({
	default: (await import('../dashboard/history')).HistoryChart,
}));

export function BalanceChart({
	points,
	currency,
	description,
	label,
	reference,
	percentage = false,
	plan,
}: {
	points: HistoryRange['points'];
	currency: Currency;
	description: string;
	label: string;
	reference: string;
	percentage?: boolean;
	plan?: number[] | undefined;
}) {
	const first = points[0];
	const last = points.at(-1);
	if (!first || !last)
		return <Empty>Pro toto období nejsou uložené žádné hodnoty.</Empty>;
	if (points.length === 1)
		return (
			<Empty>
				Jediný záznam z {date(first.date)} ·{' '}
				{percentage
					? percent(first.currentValue, false)
					: money(first.currentValue, currency, 2)}
			</Empty>
		);
	return (
		<>
			<div className="mt-4 flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
				<span>
					{date(first.date)} – {date(last.date)}
				</span>
				<div className="flex flex-wrap items-center gap-4">
					<span className="flex items-center gap-2">
						<span className="h-1 w-5 rounded bg-chart-1" />
						{label} ({percentage ? '%' : currency})
					</span>
					{plan && (
						<span className="flex items-center gap-2">
							<span className="h-0.5 w-5 rounded bg-chart-2" />
							Plán
						</span>
					)}
					<span className="flex items-center gap-2">
						<span className="w-5 border-t-2 border-dashed border-muted-foreground" />
						{reference}
					</span>
				</div>
			</div>
			<Suspense
				fallback={
					<div className="mt-3 h-52 animate-pulse rounded-lg bg-muted" />
				}
			>
				<HistoryChart
					description={description}
					range={{
						label: 'Vše',
						timeWeightedReturnPercent: null,
						points,
						series: { currency, label, reference, percentage, plan },
					}}
				/>
			</Suspense>
		</>
	);
}
