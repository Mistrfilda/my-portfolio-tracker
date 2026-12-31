import { useState, type ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { money, months, percent } from '../dashboard/format';
import { Panel } from '../dashboard/section';
import { hours, monthNames } from './format';

type Series = (number | null)[];

export function FinanceTrend({
	year,
	current,
	previous,
	count,
	time = false,
	expenses = false,
	month,
	actions,
}: {
	year: number;
	current: Series;
	previous: Series;
	count: number;
	time?: boolean;
	expenses?: boolean;
	month?: number | null;
	actions: ReactNode;
}) {
	const [selection, select] = useState<number | null>(null);
	const index = selection ?? (month ?? Math.max(1, count)) - 1;
	const format = (n: number | null | undefined) =>
		n == null ? '—' : time ? hours(n) : money(n);
	const summary = (series: Series) => {
		const rows = series.slice(0, count).filter((v) => v !== null);
		return rows.length
			? rows.reduce((a, b) => a + b, 0) / (expenses ? count : 1)
			: null;
	};
	const total = summary(current),
		before = summary(previous);
	const delta =
		before && total !== null
			? ((total - before) / Math.abs(before)) * 100
			: null;
	const values = [...current, ...previous].filter((n) => n !== null);
	const low = Math.min(0, ...values);
	const scale = 100 / Math.max(1, Math.max(0, ...values) - low);
	function bar(value: number | null | undefined, color: string) {
		return (
			<span className="relative h-full w-[34%]">
				{value != null && (
					<span
						className={cn('absolute inset-x-0 rounded-sm', color)}
						style={{
							bottom: (Math.min(0, value) - low) * scale + '%',
							height: Math.abs(value) * scale + '%',
							minHeight: 2,
						}}
					/>
				)}
			</span>
		);
	}
	return (
		<Panel title={expenses ? 'Vývoj výdajů' : 'Vývoj příjmů'} actions={actions}>
			<div className="flex flex-wrap items-end justify-between gap-2 text-xs text-muted-foreground">
				<div>
					<p>
						{expenses ? 'Měsíční průměr' : time ? 'Odpracováno' : 'Příjem'} ·{' '}
						{year} {count < 12 && count > 0 && 'do ' + months[count - 1]}
					</p>
					<strong className="mr-3 text-xl font-semibold text-foreground tabular-nums">
						{format(total)}
					</strong>
					{delta !== null && (
						<span className="rounded-md bg-muted px-2 py-1">
							{percent(delta, true, 1)} proti {year - 1}
						</span>
					)}
				</div>
				<div className="flex items-center gap-2">
					<i className="size-2.5 rounded-sm bg-chart-1" />
					{year}
					<i className="ml-2 size-2.5 rounded-sm bg-chart-2/55" />
					{year - 1}
				</div>
			</div>
			<div className="mt-4 grid grid-cols-12 gap-0.5">
				{months.map((label, i) => (
					<button
						key={label}
						type="button"
						className="rounded-md pt-2 pb-1 text-[11px] text-muted-foreground hover:bg-muted aria-pressed:bg-accent aria-pressed:text-accent-foreground"
						onFocus={() => select(i)}
						onClick={() => select(i)}
						onMouseEnter={() => select(i)}
						aria-pressed={i === index}
						aria-label={
							monthNames[i] +
							' ' +
							year +
							' · ' +
							format(current[i]) +
							' / ' +
							(year - 1) +
							' · ' +
							format(previous[i])
						}
					>
						<span className="relative mx-auto mb-2 flex h-36 max-w-14 justify-center gap-0.5">
							<span
								style={{ bottom: -low * scale + '%' }}
								className="absolute inset-x-0 border-b"
							/>
							{bar(current[i], 'bg-chart-1')}
							{bar(previous[i], 'bg-chart-2/55')}
						</span>
						{label}
					</button>
				))}
			</div>
			<div
				aria-live="polite"
				className="mt-3 flex flex-wrap justify-between gap-2 border-t pt-3 text-xs tabular-nums"
			>
				<strong>{monthNames[index]}</strong>
				<span>
					{year} · {format(current[index])}
				</span>
				<span className="text-muted-foreground">
					{year - 1} · {format(previous[index])}
				</span>
			</div>
		</Panel>
	);
}
