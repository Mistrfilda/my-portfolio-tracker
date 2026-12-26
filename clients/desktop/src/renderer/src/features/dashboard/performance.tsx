import { useState } from 'react';
import { Link } from 'react-router';
import { ArrowRight } from 'lucide-react';
import type { PerformancePeriod } from '../../../../shared/dashboard';
import { cn } from '@/lib/utils';
import { change, money, months, percent, tint, tone } from './format';
import { Panel, Segments } from './section';

const views = [
	{ value: 'map', label: 'Mapa měsíců' },
	{ value: 'chart', label: 'Graf' },
	{ value: 'years', label: 'Roční karty' },
] as const;
const metrics = [
	{
		value: 'timeWeightedReturnPercent',
		label: 'Výnos (TWR)',
		detail: 'Časově vážený výnos v %',
	},
	{
		value: 'profitIncludingIncome',
		label: 'Zisk',
		detail: 'Zisk včetně prodejů a dividend v tis. Kč',
	},
	{ value: 'netDividends', label: 'Dividendy', detail: 'Čisté dividendy v Kč' },
] as const;
type Metric = (typeof metrics)[number]['value'];
const thousands = new Intl.NumberFormat('cs-CZ', {
	maximumFractionDigits: 1,
	signDisplay: 'exceptZero',
});
const whole = new Intl.NumberFormat('cs-CZ', { maximumFractionDigits: 0 });

function label(value: number, metric: Metric) {
	if (metric === 'timeWeightedReturnPercent') return percent(value, true, 1);
	return metric === 'netDividends'
		? whole.format(value)
		: thousands.format(value / 1000);
}

function heat(value: number, max: number, dividends: boolean) {
	if (!value) return 'bg-muted text-muted-foreground';
	const intensity = Math.abs(value) / max;
	if (dividends)
		return intensity > 0.66
			? 'bg-primary text-primary-foreground'
			: intensity > 0.33
				? 'bg-primary/25 text-foreground'
				: 'bg-primary/10 text-primary';
	if (value < 0)
		return intensity > 0.66
			? 'bg-negative/40'
			: intensity > 0.33
				? 'bg-negative/25'
				: 'bg-negative/10 text-negative';
	return intensity > 0.66
		? 'bg-positive/40'
		: intensity > 0.33
			? 'bg-positive/25'
			: 'bg-positive/10 text-positive';
}

function MonthCell({
	year,
	month,
	value,
	metric,
	maximum,
	chart,
	pressed,
	onSelect,
}: {
	year: number;
	month: number;
	value: number | undefined;
	metric: Metric;
	maximum: number;
	chart: boolean;
	pressed: boolean;
	onSelect: () => void;
}) {
	const name = months[month - 1];
	const dividends = metric === 'netDividends';
	const display = value === undefined ? '—' : label(value, metric);
	const height =
		(Math.abs(value ?? 0) / (maximum || 1)) * (dividends ? 100 : 50);
	const negative = (value ?? 0) < 0;
	const bottom = dividends ? 0 : negative ? 50 - height : 50;
	return (
		<button
			disabled={value === undefined}
			className={cn(
				'min-w-0 rounded-md py-2.5 hover:brightness-95 aria-pressed:ring-2 aria-pressed:ring-primary aria-pressed:ring-offset-1 aria-pressed:ring-offset-card',
				chart
					? 'hover:bg-muted max-xl:text-[10px]'
					: value === undefined
						? 'bg-muted/50 text-muted-foreground'
						: heat(value, maximum, dividends),
			)}
			title={display}
			aria-label={name + ' ' + year + ' · ' + display}
			aria-pressed={pressed}
			onClick={onSelect}
		>
			{!chart && (
				<span className="mb-1 block font-normal xl:hidden">{name}</span>
			)}
			<span className="block truncate">{display}</span>
			{chart && (
				<>
					<span className="relative my-2 block h-36">
						<span
							className={cn(
								'absolute inset-x-0 border-t',
								dividends ? 'bottom-0' : 'bottom-1/2',
							)}
						/>
						<span
							className={cn(
								'absolute inset-x-[16%] rounded-sm',
								dividends
									? 'bg-chart-1'
									: negative
										? 'bg-negative'
										: 'bg-positive',
							)}
							style={{ height: height + '%', bottom: bottom + '%' }}
						/>
					</span>
					{name}
				</>
			)}
		</button>
	);
}

function PeriodDetail({ period }: { period: PerformancePeriod }) {
	const { year, month, profitIncludingIncome, timeWeightedReturnPercent } =
		period;
	return (
		<article className="rounded-xl border p-4 tabular-nums">
			<div className="flex items-center justify-between gap-2 text-sm font-semibold">
				<h3>
					{month ? months[month - 1] : 'Rok'} {year}
				</h3>
				<span
					className={cn('rounded-md px-2 py-1', tint(profitIncludingIncome))}
				>
					{change(profitIncludingIncome)}
				</span>
			</div>
			<dl className="mt-3 space-y-2 text-xs">
				{[
					['Hodnota', money(period.currentValue)],
					['Investováno', money(period.investedAmount)],
					['Realizované zisky', change(period.realizedProfit)],
					['Čisté dividendy', money(period.netDividends)],
				].map(([key, amount]) => (
					<div key={key} className="flex justify-between gap-2">
						<dt className="text-muted-foreground">{key}</dt>
						<dd className="font-medium">{amount}</dd>
					</div>
				))}
				<div className="flex justify-between gap-2 border-t pt-2 font-semibold">
					<dt>Výnos (TWR)</dt>
					<dd className={tone(timeWeightedReturnPercent)}>
						{percent(timeWeightedReturnPercent)}
					</dd>
				</div>
			</dl>
			<Link
				className="mt-3 inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
				to={'/statistics?year=' + year + (month ? '&month=' + month : '')}
				aria-label={
					'Podrobné statistiky · ' +
					(month ? months[month - 1] : 'Rok') +
					' ' +
					year
				}
			>
				Podrobné statistiky{' '}
				<ArrowRight className="size-3.5" aria-hidden="true" />
			</Link>
		</article>
	);
}

export function Performance({ periods }: { periods: PerformancePeriod[] }) {
	const [view, setView] = useState<(typeof views)[number]['value']>('map');
	const [metric, setMetric] = useState<Metric>('timeWeightedReturnPercent');
	const [selection, select] = useState<{
		year: number;
		month: number | null;
	} | null>(null);
	const years = periods.filter((period) => period.month === null);
	const byMonth = periods.filter((period) => period.month !== null);
	const active =
		years.find((period) => period.year === selection?.year) ?? years[0];
	if (!active) return null;
	const chosen = byMonth.filter((period) => period.year === active.year);
	const selected =
		selection?.year === active.year && selection.month === null
			? null
			: (chosen.find((period) => period.month === selection?.month) ??
				chosen[0]);
	const maximum = Math.max(
		0,
		...byMonth.map((period) => Math.abs(period[metric])),
	);
	const chart = view === 'chart';
	return (
		<Panel
			title="Výkonnost portfolia"
			description={
				view === 'years'
					? 'Porovnání výkonnosti po jednotlivých letech'
					: metrics.find((item) => item.value === metric)?.detail
			}
			actions={
				view !== 'years' && (
					<Segments
						label="Metrika"
						options={metrics}
						value={metric}
						onChange={setMetric}
					/>
				)
			}
		>
			<div className="flex items-center justify-between gap-2">
				<Segments
					label="Zobrazení výkonnosti"
					options={views}
					value={view}
					onChange={setView}
				/>
				{view !== 'years' && (
					<select
						aria-label="Vybraný rok"
						value={active.year}
						className="rounded-lg border bg-card px-3 py-1.5 text-sm font-medium"
						onChange={(event) =>
							select({
								year: Number(event.target.value),
								month: selected?.month ?? 12,
							})
						}
					>
						{years.map(({ year }) => (
							<option key={year}>{year}</option>
						))}
					</select>
				)}
			</div>
			{view !== 'years' && (
				<div className="mt-4">
					<div className="py-1">
						<div className="space-y-1 px-1 text-center text-xs tabular-nums">
							{!chart && (
								<div className="hidden grid-cols-[3rem_repeat(12,minmax(0,1fr))_1.25fr] gap-1 pb-1 text-muted-foreground xl:grid">
									<span className="text-left">Rok</span>
									{months.map((name) => (
										<span key={name}>{name}</span>
									))}
									<span>Celkem</span>
								</div>
							)}
							{(chart ? [active] : years).map((annual) => {
								const row = byMonth.filter(
									(period) => period.year === annual.year,
								);
								return (
									<div
										key={annual.year}
										className={cn(
											'grid items-stretch gap-1 font-semibold',
											chart
												? 'grid-cols-12'
												: 'grid-cols-6 xl:grid-cols-[3rem_repeat(12,minmax(0,1fr))_1.25fr]',
											annual.year !== active.year && 'max-xl:hidden',
										)}
									>
										{!chart && (
											<span className="hidden self-center text-left xl:block">
												{annual.year}
											</span>
										)}
										{months.map((name, index) => (
											<MonthCell
												key={name}
												year={annual.year}
												month={index + 1}
												value={
													row.find((period) => period.month === index + 1)?.[
														metric
													]
												}
												metric={metric}
												maximum={maximum}
												chart={chart}
												pressed={
													active.year === annual.year &&
													selected?.month === index + 1
												}
												onSelect={() =>
													select({ year: annual.year, month: index + 1 })
												}
											/>
										))}
										{!chart && (
											<button
												className="col-span-6 rounded-md bg-muted py-2 aria-pressed:ring-2 aria-pressed:ring-primary xl:col-span-1"
												aria-label={'Celkem ' + annual.year}
												aria-pressed={active.year === annual.year && !selected}
												onClick={() =>
													select({ year: annual.year, month: null })
												}
											>
												<span className="xl:hidden">
													Celkem {annual.year} ·{' '}
												</span>
												{label(annual[metric], metric)}
											</button>
										)}
									</div>
								);
							})}
						</div>
					</div>
					<p className="mt-2 text-xs text-muted-foreground">
						Vyberte měsíc pro detail. Pomlčka značí chybějící údaje.
					</p>
				</div>
			)}
			<div className="mt-4 grid grid-cols-2 gap-3" aria-live="polite">
				{view === 'years' ? (
					years.map((period) => (
						<PeriodDetail key={period.year} period={period} />
					))
				) : (
					<>
						{selected && <PeriodDetail period={selected} />}
						<PeriodDetail period={active} />
					</>
				)}
			</div>
		</Panel>
	);
}
