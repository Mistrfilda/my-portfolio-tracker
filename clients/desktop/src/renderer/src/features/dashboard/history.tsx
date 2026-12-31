import { useEffect, useRef, useState } from 'react';
import {
	CategoryScale,
	Chart,
	Filler,
	LineController,
	LineElement,
	LinearScale,
	PointElement,
	Tooltip,
} from 'chart.js';
import type { Currency, HistoryRange } from '../../../../shared/dashboard';
import { cn } from '@/lib/utils';
import { change, date, money, percent, tint, tone, unitPrice } from './format';
import { Panel, Segments } from './section';

Chart.register(
	LineController,
	LineElement,
	PointElement,
	CategoryScale,
	LinearScale,
	Filler,
	Tooltip,
);

const axis = new Intl.NumberFormat('cs-CZ', {
	notation: 'compact',
	maximumFractionDigits: 2,
});
const month = new Intl.DateTimeFormat('cs-CZ', {
	month: 'short',
	year: 'numeric',
	timeZone: 'UTC',
});
const day = new Intl.DateTimeFormat('cs-CZ', {
	day: 'numeric',
	month: 'numeric',
	timeZone: 'UTC',
});
const titles = {
	'1T': '1 týden',
	'1M': '1 měsíc',
	'6M': '6 měsíců',
	'1R': '1 rok',
	'3R': '3 roky',
	['Vše']: 'Celá historie',
};

interface PriceRange {
	label: '1D' | '5D' | '1M' | '2M' | '3M' | '6M' | '1R';
	average?: number | null;
	purchases?: { date: string; price: number; pieces: number }[];
	currency: Currency;
	points: { date: string; price: number }[];
}

interface BalanceRange extends HistoryRange {
	series?: {
		currency: Currency;
		label: string;
		reference: string;
		percentage?: boolean;
		plan?: number[] | undefined;
	};
}

function draw(canvas: HTMLCanvasElement, range: BalanceRange | PriceRange) {
	const { label, points } = range;
	const purchases = 'currency' in range ? (range.purchases ?? []) : [];
	const average = 'currency' in range ? range.average : null;
	const dates = points.map((point) => point.date);
	const prices: (number | null)[] = points.map((point) =>
		'price' in point ? point.price : point.currentValue,
	);
	if (purchases.length) {
		const quotes = new Set(dates);
		for (const { date } of purchases) {
			if (quotes.has(date)) continue;
			quotes.add(date);
			const next = dates.findIndex((day) => day > date);
			const index = next === -1 ? dates.length : next;
			dates.splice(index, 0, date);
			prices.splice(index, 0, null);
		}
	}
	const finalQuote = dates.lastIndexOf(points.at(-1)?.date ?? '');
	const lots = new Map<string, { price: number; pieces: number }[]>();
	for (const purchase of purchases) {
		const day = lots.get(purchase.date) ?? [];
		day.push(purchase);
		lots.set(purchase.date, day);
	}
	const currency = 'currency' in range ? range.currency : null;
	const series = 'series' in range ? range.series : undefined;
	const styles = getComputedStyle(canvas);
	const line = styles.getPropertyValue('--chart-1');
	const text = styles.getPropertyValue('--muted-foreground');
	const grid = styles.getPropertyValue('--border');
	const daily =
		label === '1T' ||
		label === '1M' ||
		(!!series &&
			points.length > 0 &&
			Date.parse(points.at(-1)!.date) - Date.parse(points[0]!.date) <
				120 * 86400000);
	const format = daily || currency ? day : month;
	return new Chart(canvas, {
		type: 'line',
		data: {
			labels: dates,
			datasets: [
				{
					label: currency ? 'Cena' : (series?.label ?? 'Hodnota'),
					data: prices,
					spanGaps: true,
					borderColor: line,
					borderWidth: 3,
					fill: 'start',
					pointRadius: (ctx) =>
						ctx.dataIndex === finalQuote
							? 4
							: daily && points.length <= 8
								? 3
								: 0,
					pointBackgroundColor: line,
					pointBorderColor: styles.getPropertyValue('--card'),
					pointBorderWidth: 2,
					backgroundColor: ({ chart }) => {
						const area = chart.chartArea;
						if (!area) return 'transparent';
						const gradient = chart.ctx.createLinearGradient(
							0,
							area.top,
							0,
							area.bottom,
						);
						gradient.addColorStop(
							0,
							'color-mix(in srgb, ' + line + ' 22%, transparent)',
						);
						gradient.addColorStop(
							1,
							'color-mix(in srgb, ' + line + ' 0%, transparent)',
						);
						return gradient;
					},
				},
				...(average
					? [
							{
								label: 'Průměrný nákup',
								data: dates.map(() => average),
								borderDash: [5, 5],
								borderWidth: 2,
								borderColor: styles.getPropertyValue('--chart-2'),
							},
						]
					: []),
				...Array.from(
					{
						length: Math.max(
							0,
							...Array.from(lots.values(), (day) => day.length),
						),
					},
					(_, i) => ({
						label: 'Nákup',
						showLine: false,
						order: -1,
						pointRadius: 5,
						pointHoverRadius: 7,
						pointBackgroundColor: styles.getPropertyValue('--positive'),
						pointBorderColor: styles.getPropertyValue('--card'),
						pointBorderWidth: 2,
						data: dates.map((d) => lots.get(d)?.[i]?.price ?? null),
					}),
				),
				...(series?.plan
					? [
							{
								label: 'Plán',
								data: series.plan,
								borderWidth: 2,
								borderColor: styles.getPropertyValue('--chart-2'),
								backgroundColor: styles.getPropertyValue('--chart-2'),
							},
						]
					: []),
				...('currency' in range
					? []
					: [
							{
								label: series?.reference ?? 'Investováno',
								data: range.points.map((point) => point.investedAmount),
								borderDash: [5, 5],
								borderColor: text,
								borderWidth: 2,
								backgroundColor: text,
							},
						]),
			],
		},
		options: {
			responsive: true,
			maintainAspectRatio: false,
			animation: false,
			interaction: { intersect: false, mode: 'index' },
			elements: {
				point: { radius: 0, hoverRadius: 4 },
				line: { borderJoinStyle: 'round' },
			},
			plugins: {
				tooltip: {
					callbacks: {
						title: (items) => date(items[0]!.label),
						label: (item) =>
							item.dataset.label +
							'  ' +
							(currency
								? unitPrice(item.parsed.y!, currency)
								: series?.percentage
									? percent(item.parsed.y!, false)
									: money(item.parsed.y!, series?.currency, series ? 2 : 0)),
					},
				},
			},
			scales: {
				x: {
					grid: { display: false },
					border: { display: false },
					ticks: {
						maxTicksLimit: 9,
						maxRotation: 0,
						autoSkipPadding: 20,
						color: text,
						callback(value) {
							return format.format(
								new Date(this.getLabelForValue(Number(value))),
							);
						},
					},
				},
				y: {
					border: { display: false, dash: [3, 4] },
					grid: { color: grid, drawTicks: false },
					ticks: {
						padding: 8,
						maxTicksLimit: 6,
						color: text,
						callback: (v) =>
							currency && Math.abs(Number(v)) < 1
								? Number(v).toLocaleString('cs-CZ', {
										maximumSignificantDigits: 5,
									})
								: series?.percentage
									? percent(Number(v), false)
									: axis.format(Number(v)),
					},
				},
			},
		},
	});
}

export function HistoryChart({
	range,
	description,
}: {
	range: BalanceRange | PriceRange;
	description: string;
}) {
	const ref = useRef<HTMLCanvasElement>(null);
	useEffect(() => {
		const canvas = ref.current;
		if (!canvas) return;
		let chart = draw(canvas, range);
		const observer = new MutationObserver(() => {
			chart.destroy();
			chart = draw(canvas, range);
		});
		observer.observe(document.documentElement, {
			attributes: true,
			attributeFilter: ['class'],
		});
		return () => {
			observer.disconnect();
			chart.destroy();
		};
	}, [range]);
	return (
		<div
			className={cn(
				'relative mt-3 h-52 min-w-0',
				!('series' in range) && 'xl:h-60',
			)}
		>
			<canvas
				ref={ref}
				className="max-h-full max-w-full"
				role="img"
				aria-label={description}
			/>
		</div>
	);
}

export default function History({ ranges }: { ranges: HistoryRange[] }) {
	const [label, setLabel] = useState<HistoryRange['label']>('1R');
	const range = ranges.find((item) => item.label === label) ?? ranges.at(-1);
	if (!range) return null;
	const first = range.points[0]!;
	const last = range.points.at(-1)!;
	const difference = last.currentValue - first.currentValue;
	const twr = range.timeWeightedReturnPercent;
	return (
		<Panel
			title="Vývoj hodnoty portfolia"
			description={date(first.date) + ' – ' + date(last.date)}
			actions={
				<Segments
					label="Období grafu"
					value={range.label}
					onChange={setLabel}
					options={ranges.map(({ label }) => ({
						value: label,
						label,
						title: titles[label],
					}))}
				/>
			}
		>
			<div
				aria-live="polite"
				className="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted-foreground tabular-nums"
			>
				<span>
					Změna včetně vkladů{' '}
					<strong className={cn('ml-1 font-semibold', tone(difference))}>
						{change(difference)}
					</strong>
				</span>
				<span
					className={cn(
						'rounded-md px-2 py-1 text-xs font-semibold',
						tint(twr),
					)}
				>
					TWR {percent(twr)}
				</span>
				<div className="ml-auto flex gap-4 text-xs">
					<span className="flex items-center gap-2">
						<span className="h-1 w-5 rounded bg-chart-1" />
						Hodnota
					</span>
					<span className="flex items-center gap-2">
						<span className="w-5 border-t-2 border-dashed border-muted-foreground" />
						Investováno
					</span>
				</div>
			</div>
			<HistoryChart
				range={range}
				description="Vývoj hodnoty portfolia a investované částky v korunách"
			/>
			<table className="sr-only">
				<caption>Historické zůstatky portfolia</caption>
				<thead>
					<tr>
						<th>Datum</th>
						<th>Hodnota</th>
						<th>Investováno</th>
					</tr>
				</thead>
				<tbody>
					{range.points.map((point, i) => (
						<tr key={i}>
							<th>{date(point.date)}</th>
							<td>{money(point.currentValue)}</td>
							<td>{money(point.investedAmount)}</td>
						</tr>
					))}
				</tbody>
			</table>
		</Panel>
	);
}
