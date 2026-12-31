import { useState } from 'react';
import type { StockResearch } from '../../../../shared/research';
import { Button } from '@/components/ui/button';
import type { Currency } from '../../../../shared/dashboard';
import { HistoryChart } from '../dashboard/history';
import {
	date,
	money,
	percent,
	tint,
	tone,
	unitPrice,
} from '../dashboard/format';
import { Empty, Panel, Segments } from '../dashboard/section';
import { targetChange } from './format';

const days = {
	'1D': 1,
	'5D': 5,
	'1M': 30,
	'2M': 60,
	'3M': 90,
	'6M': 180,
	'1R': 365,
};
const periods = [
	{ label: '1D', value: '1D' },
	{ label: '5D', value: '5D' },
	{ label: '1M', value: '1M' },
	{ label: '2M', value: '2M' },
	{ label: '3M', value: '3M' },
	{ label: '6M', value: '6M' },
	{ label: '1R', value: '1R' },
] as const;

export default function PriceHistory({
	ticker,
	research,
	currency,
	generatedAt,
	history,
	description,
}: {
	ticker?: string;
	research?: StockResearch;
	currency: Currency;
	generatedAt: string;
	history: { date: string; price: number }[];
	description: string;
}) {
	const [label, setLabel] = useState<(typeof periods)[number]['value']>('1R');
	const [markers, showMarkers] = useState(true);
	const [line, showLine] = useState(true);
	const purchases = research?.purchases ?? [];
	const count = purchases.reduce((sum, p) => sum + p.pieces, 0);
	const cost = purchases.reduce((sum, p) => sum + p.pieces * p.price, 0);
	const average = count ? cost / count : null;
	const latest = research?.valuation.quote.price;
	const gain = latest == null ? null : latest * count - cost;
	const net = research?.netDividends;
	const priceShare =
		gain !== null && gain >= 0 && net != null && net >= 0 && gain + net > 0
			? (gain / (gain + net)) * 100
			: null;
	const since = new Date(generatedAt.slice(0, 10));
	since.setUTCDate(since.getUTCDate() - days[label]);
	const start = since.toISOString().slice(0, 10);
	const points =
		label === '1D'
			? history.slice(-2)
			: history.filter((point) => point.date >= start);
	const first = points[0];
	const last = points.at(-1);
	const visible = purchases.filter(
		(p) => first && last && p.date >= first.date && p.date <= last.date,
	);
	const change =
		first && last && points.length > 1
			? targetChange(last.price, first.price)
			: null;
	return (
		<>
			<Panel
				title={ticker ? 'Vývoj ceny · ' + ticker : 'Vývoj ceny'}
				caption={
					first && last ? date(first.date) + ' – ' + date(last.date) : undefined
				}
				actions={
					<Segments
						label="Období grafu"
						value={label}
						options={
							research
								? periods
								: periods.filter((p) => ['1M', '6M', '1R'].includes(p.value))
						}
						onChange={setLabel}
					/>
				}
			>
				{first && last && points.length > 1 ? (
					<>
						<div className="flex flex-wrap items-center gap-3 text-sm font-medium tabular-nums">
							{unitPrice(first.price, currency)} →{' '}
							{unitPrice(last.price, currency)}
							<span
								className={
									'rounded-md px-2 py-1 text-xs font-semibold ' + tint(change)
								}
							>
								{percent(change)}
							</span>
						</div>
						<HistoryChart
							description={description}
							range={{
								label,
								currency,
								points,
								average: line ? average : null,
								purchases: markers ? visible : [],
							}}
						/>
						{research && (
							<div className="mt-3 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
								{average !== null && (
									<Button
										size="xs"
										variant={line ? 'secondary' : 'outline'}
										aria-pressed={line}
										onClick={() => showLine(!line)}
									>
										Průměrný nákup {unitPrice(average, currency)}
									</Button>
								)}
								{visible.length > 0 && (
									<Button
										size="xs"
										variant={markers ? 'secondary' : 'outline'}
										aria-pressed={markers}
										onClick={() => showMarkers(!markers)}
									>
										Nákupy ({visible.length})
									</Button>
								)}
								<span className="ml-auto">
									Min.{' '}
									{unitPrice(Math.min(...points.map((p) => p.price)), currency)}{' '}
									· Max.{' '}
									{unitPrice(Math.max(...points.map((p) => p.price)), currency)}
								</span>
							</div>
						)}
					</>
				) : (
					<Empty>Pro zvolené období není dost cenových záznamů.</Empty>
				)}
			</Panel>
			{research && (count > 0 || !!net) && (
				<Panel
					title="Výsledek včetně dividend"
					description="Změna ceny otevřených pozic a všechny evidované čisté dividendy této akcie."
				>
					<dl className="grid grid-cols-3 gap-3 text-xs text-muted-foreground">
						{(
							[
								['Změna ceny', gain],
								['Čisté dividendy', net ?? null],
								['Celkem', gain === null || net == null ? null : gain + net],
							] as const
						).map(([name, value]) => (
							<div key={name} className="rounded-xl bg-muted/50 p-3">
								<dt>{name}</dt>
								<dd className={'mt-1 text-lg font-semibold ' + tone(value)}>
									{value === null ? '—' : money(value, currency, 2)}
								</dd>
							</div>
						))}
					</dl>
					{priceShare !== null && (
						<div className="mt-4 text-xs tabular-nums text-muted-foreground">
							<div className="mb-1.5 flex flex-wrap justify-between gap-2">
								<span>Změna ceny · {percent(priceShare, false, 1)}</span>
								<span>
									Čisté dividendy · {percent(100 - priceShare, false, 1)}
								</span>
							</div>
							<div className="h-2 overflow-hidden rounded-full bg-positive">
								<div
									className="h-full bg-chart-1"
									style={{ width: priceShare + '%' }}
								/>
							</div>
						</div>
					)}
					{net === null && (
						<p className="mt-2 text-xs text-warning">
							Dividendy jsou v jiné měně. Součet není k dispozici.
						</p>
					)}
					{!!count && (
						<details className="mt-4">
							<summary className="cursor-pointer text-sm font-medium">
								Otevřené nákupy ({purchases.length})
							</summary>
							<table className="mt-3 w-full text-right text-xs tabular-nums">
								<thead className="text-muted-foreground">
									<tr>
										<th className="text-left">Datum</th>
										<th>Kusy</th>
										<th>Cena / ks</th>
										<th>Investováno</th>
										<th>Výsledek</th>
									</tr>
								</thead>
								<tbody className="divide-y">
									{purchases.map((p, i) => (
										<tr key={i}>
											<td className="py-2 text-left">{date(p.date)}</td>
											<td>{p.pieces}</td>
											<td>{unitPrice(p.price, currency)}</td>
											<td>{money(p.price * p.pieces, currency, 2)}</td>
											<td>
												{latest == null
													? '—'
													: money((latest - p.price) * p.pieces, currency, 2)}
											</td>
										</tr>
									))}
								</tbody>
							</table>
						</details>
					)}
				</Panel>
			)}
		</>
	);
}
