import { useState } from 'react';
import type { StatisticPeriod } from '../../../../shared/statistics';
import { cn } from '@/lib/utils';
import { change, months, percent } from '../dashboard/format';
import { Panel, Segments } from '../dashboard/section';
import { Button } from '@/components/ui/button';

const metrics = [
	{ value: 'totalProfit', label: 'Výsledek' },
	{ value: 'timeWeightedReturnPercent', label: 'Výnos (TWR)' },
	{ value: 'netDividends', label: 'Dividendy' },
] as const;
type Metric = (typeof metrics)[number]['value'];

export function MonthlyChart({
	items,
	primary,
	comparison,
	choose,
}: {
	items: StatisticPeriod[];
	primary: StatisticPeriod;
	comparison?: StatisticPeriod;
	choose: (period: StatisticPeriod) => void;
}) {
	const [metric, setMetric] = useState<Metric>('totalProfit');
	const series = (year: number) =>
		months.map((_, index) =>
			items.find((item) => item.year === year && item.month === index + 1),
		);
	const first = series(primary.year);
	const second =
		comparison && comparison.year !== primary.year
			? series(comparison.year)
			: [];
	const annual = items.find(
		(item) => item.year === primary.year && item.month === null,
	);
	const values = [...first, ...second].map(
		(entry) => entry?.summary[metric] ?? 0,
	);
	const top = Math.max(0, ...values);
	const bottom = Math.min(0, ...values);
	const scale = 100 / (top - bottom || 1);
	const baseline = -bottom * scale;
	const format = (value: number) =>
		metric === 'timeWeightedReturnPercent' ? percent(value) : change(value);
	function bar(period: StatisticPeriod | undefined, muted: boolean) {
		if (!period) return <span className="w-1/3" />;
		const value = period.summary[metric];
		return (
			<span
				className={cn('relative h-full', second.length ? 'w-1/3' : 'w-1/2')}
			>
				<span
					className={cn(
						'absolute inset-x-0 rounded-sm',
						muted ? 'bg-chart-2/70' : 'bg-chart-1',
					)}
					style={{
						height: Math.abs(value) * scale + '%',
						minHeight: value === 0 ? 2 : 1,
						bottom: baseline + Math.min(0, value) * scale + '%',
					}}
				/>
			</span>
		);
	}
	if (!first.some(Boolean) && !second.some(Boolean)) return null;
	return (
		<Panel
			title="Výsledky po měsících"
			actions={
				<Segments
					label="Metrika grafu"
					value={metric}
					options={metrics}
					onChange={setMetric}
				/>
			}
		>
			<div className="mb-3 flex flex-wrap items-center gap-4 text-xs text-muted-foreground">
				<span className="flex items-center gap-2">
					<span className="size-2.5 rounded-sm bg-chart-1" />
					{primary.year}
				</span>
				{second.length > 0 && (
					<span className="flex items-center gap-2">
						<span className="size-2.5 rounded-sm bg-chart-2/70" />
						{comparison!.year}
					</span>
				)}
				<span>{metric === 'timeWeightedReturnPercent' ? 'v %' : 'v Kč'}</span>
				{annual && primary.month !== null && (
					<Button
						className="ml-auto"
						size="xs"
						variant="outline"
						onClick={() => choose(annual)}
					>
						Celý rok {primary.year}
					</Button>
				)}
			</div>
			<div className="grid grid-cols-12 gap-1">
				{months.map((name, index) => {
					const item = first[index];
					const other = second[index];
					const description = [item, other]
						.filter((p) => p !== undefined)
						.map((p) => p.year + ' · ' + format(p.summary[metric]))
						.join(' / ');
					return (
						<button
							key={name}
							type="button"
							className="min-w-0 rounded-md py-2 text-xs font-medium tabular-nums hover:enabled:bg-muted aria-pressed:bg-primary/10 aria-pressed:text-primary disabled:text-muted-foreground"
							aria-label={name + ' ' + (description || 'bez údajů')}
							title={name + ' ' + (description || 'bez údajů')}
							aria-pressed={primary.month === index + 1}
							disabled={!item}
							onClick={() => item && choose(item)}
						>
							<span className="relative mb-2 flex h-28 items-end justify-center gap-0.5 [@media(max-height:700px)]:h-16">
								<span
									className="absolute -inset-x-0.5 border-t border-muted-foreground/50"
									style={{ bottom: baseline + '%' }}
								/>
								{bar(item, false)}
								{second.length > 0 && bar(other, true)}
							</span>
							{name}
							<span
								className="mt-1 block truncate text-[10px] text-muted-foreground lg:text-[11px]"
								aria-hidden="true"
							>
								{item
									? metric === 'timeWeightedReturnPercent'
										? percent(item.summary[metric], false, 1)
										: item.summary[metric].toLocaleString('cs-CZ', {
												notation: 'compact',
												maximumFractionDigits: 1,
											})
									: '—'}
							</span>
						</button>
					);
				})}
			</div>
			<p className="mt-2 text-xs text-muted-foreground">
				{second.length > 0 && primary.month === comparison?.month
					? 'Kliknutím porovnáte stejný měsíc v obou letech.'
					: 'Kliknutím vyberete měsíc.'}{' '}
				Čísla pod grafem platí pro rok {primary.year}.
			</p>
		</Panel>
	);
}
