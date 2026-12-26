import { useState } from 'react';
import {
	ArrowDownLeft,
	ArrowUpRight,
	ChevronDown,
	Coins,
	Landmark,
	TrendingUp,
} from 'lucide-react';
import type {
	ClosedHolding,
	ClosedPortfolio,
	ExchangeRatesMode,
	ReportsBridge,
} from '../../../../shared/reports';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { change, date, money, percent, tint, tone } from '../dashboard/format';
import { Empty, Panel, Segments } from '../dashboard/section';
import { Metric } from '../dashboard/totals';
import { normalize } from '../stocks/filter';
import { ResearchButton } from '../research/research-dialog';
import { ReportLayout, ReportSearch } from './report-layout';
import { useReport } from './use-report';

const load: ReportsBridge['closed'] = (year, rates) =>
	window.desktop!.reports.closed(year, rates);
const rateOptions = [
	{ value: 'closing', label: 'Kurz při prodeji' },
	{ value: 'historical', label: 'Historické kurzy' },
] as const;
const duration = new Intl.NumberFormat('cs-CZ', {
	style: 'unit',
	unit: 'day',
	unitDisplay: 'long',
	useGrouping: false,
});

export function ClosedPositions() {
	const [year, setYear] = useState<number | null>(null);
	const [rates, setRates] = useState<ExchangeRatesMode>('closing');
	const report = useReport(load, year, rates);
	const data = report.view?.data;
	const years = data?.yearlyGains.map((entry) => entry.year) ?? [];
	if (year !== null && !years.includes(year)) years.unshift(year);
	return (
		<ReportLayout
			title="Uzavřené pozice"
			{...report}
			controls={
				<>
					<label className="flex items-center gap-3 text-sm font-medium">
						Rok prodeje
						<select
							className="rounded-lg border bg-card px-3 py-2"
							value={year ?? ''}
							onChange={(event) =>
								setYear(event.target.value ? Number(event.target.value) : null)
							}
						>
							<option value="">Celá historie</option>
							{years.map((y) => (
								<option key={y}>{y}</option>
							))}
						</select>
					</label>
					<Segments
						label="Přepočet do CZK"
						value={rates}
						options={rateOptions}
						onChange={setRates}
					/>
				</>
			}
		>
			<p className="text-xs text-muted-foreground">
				{rates === 'closing'
					? 'Nákup i prodej přepočteny kurzem ze dne prodeje, stejně jako na dashboardu.'
					: 'Nákup přepočten kurzem ze dne nákupu, prodej kurzem ze dne prodeje.'}
			</p>
			{data && (
				<>
					{data.items.length > 0 && <ClosedMetrics data={data} />}
					{data.yearlyGains.length > 0 && (
						<Gains data={data} select={setYear} />
					)}
					{data.items.length ? (
						<Sales data={data} />
					) : (
						<Empty>
							{year === null
								? 'Zatím nemáte žádné uzavřené akciové pozice.'
								: 'V tomto roce nemáte žádné prodeje.'}
						</Empty>
					)}
				</>
			)}
		</ReportLayout>
	);
}

function ClosedMetrics({ data }: { data: ClosedPortfolio }) {
	const { totals, year, items } = data;
	return (
		<div className="grid grid-cols-2 gap-3 min-[1100px]:grid-cols-4">
			<Metric
				label="Náklady"
				icon={ArrowUpRight}
				value={money(totals.cost)}
				caption={'Společnosti ' + items.length}
			/>
			<Metric
				label="Prodáno za"
				icon={ArrowDownLeft}
				value={money(totals.proceeds)}
				caption={
					'Prodeje ' + items.reduce((sum, row) => sum + row.sales.length, 0)
				}
			/>
			<Metric
				label="Zisk z prodejů"
				icon={TrendingUp}
				iconColor={tint(totals.gain)}
				color={tone(totals.gain)}
				value={change(totals.gain)}
				caption={
					year === null
						? 'Bez dividend'
						: 'Výnos ' + percent(totals.returnPercent)
				}
			/>
			{year === null ? (
				<Metric
					label="Celkem s dividendami"
					icon={Landmark}
					color={tone(totals.result)}
					value={change(totals.result)}
					caption={'Výnos ' + percent(totals.returnPercent)}
				/>
			) : (
				<Metric
					label="Čisté dividendy"
					icon={Coins}
					value={money(totals.dividends)}
					caption="Mimo výsledek prodejů"
				/>
			)}
		</div>
	);
}

function Gains({
	data,
	select,
}: {
	data: ClosedPortfolio;
	select: (year: number | null) => void;
}) {
	const max = Math.max(
		1,
		...data.yearlyGains.map((item) => Math.abs(item.gain)),
	);
	return (
		<Panel
			title="Zisk z prodejů po letech"
			caption="Bez dividend"
			collapsible
			actions={
				data.year !== null && (
					<Button
						variant="ghost"
						size="sm"
						className="text-primary"
						onClick={() => select(null)}
					>
						Všechny roky
					</Button>
				)
			}
		>
			<div className="grid grid-cols-3 gap-2 xl:grid-cols-5">
				{data.yearlyGains.map(({ year, gain }) => (
					<button
						key={year}
						aria-pressed={year === data.year}
						onClick={() => select(data.year === year ? null : year)}
						className="rounded-lg border border-transparent bg-muted/50 px-3 py-2 text-left tabular-nums hover:bg-muted aria-pressed:border-primary aria-pressed:bg-primary/5"
					>
						<span className="flex flex-wrap items-baseline justify-between gap-1 text-xs text-muted-foreground">
							{year}{' '}
							<strong className={cn('text-sm font-semibold', tone(gain))}>
								{change(gain)}
							</strong>
						</span>
						<span className="mt-2 block h-1.5 rounded-full bg-muted">
							<span
								className={cn(
									'block h-full rounded-full',
									gain < 0 ? 'bg-negative' : 'bg-positive',
								)}
								style={{ width: (Math.abs(gain) / max) * 100 + '%' }}
							/>
						</span>
					</button>
				))}
			</div>
		</Panel>
	);
}

const columns =
	'grid grid-cols-[minmax(0,1.4fr)_1fr_1fr_1fr_1.25rem] xl:grid-cols-[minmax(0,1.6fr)_1fr_1fr_1fr_1fr_1fr_1.25rem] gap-3 items-center text-right';
function Sales({ data }: { data: ClosedPortfolio }) {
	const [query, setQuery] = useState('');
	const [sort, setSort] = useState('result');
	const [broker, setBroker] = useState('');
	const brokers = [
		...new Set(
			data.items.flatMap((row) =>
				row.sales.flatMap((sale) => (sale.broker ? [sale.broker] : [])),
			),
		),
	].sort();
	const term = normalize(query.trim());
	const items = data.items
		.filter(
			({ stock, sales }) =>
				normalize(stock.name + ' ' + stock.ticker).includes(term) &&
				(!broker || sales.some((sale) => sale.broker === broker)),
		)
		.sort((a, b) => {
			if (sort === 'recent') return b.lastSale.localeCompare(a.lastSale);
			if (sort === 'name')
				return a.stock.name.localeCompare(b.stock.name, 'cs-CZ');
			return sort === 'loss'
				? a.totals.result - b.totals.result
				: b.totals.result - a.totals.result;
		});
	return (
		<Panel
			title="Prodané akcie"
			caption={items.length + ' z ' + data.items.length}
			description={
				data.year === null
					? 'Výsledek zahrnuje všechny čisté dividendy dané společnosti.'
					: 'Dividendy prodaných titulů za rok ' +
						data.year +
						' jsou uvedené zvlášť.'
			}
		>
			<div className="mb-4 flex flex-wrap items-center gap-2">
				<ReportSearch value={query} onChange={setQuery} />
				{brokers.length > 0 && (
					<select
						aria-label="Účet brokera"
						value={broker}
						onChange={(event) => setBroker(event.target.value)}
						className="h-9 max-w-48 rounded-lg border bg-card px-2 text-sm"
					>
						<option value="">Všichni brokeři</option>
						{brokers.map((name) => (
							<option key={name}>{name}</option>
						))}
					</select>
				)}
				<select
					aria-label="Řazení prodejů"
					value={sort}
					onChange={(event) => setSort(event.target.value)}
					className="ml-auto h-9 rounded-lg border bg-card px-2 text-sm"
				>
					<option value="result">Nejvyšší výsledek</option>
					<option value="loss">Nejnižší výsledek</option>
					<option value="recent">Poslední prodej</option>
					<option value="name">Společnost A–Z</option>
				</select>
			</div>
			{broker && (
				<p className="mb-3 text-xs text-muted-foreground">
					Součty zahrnují všechny účty. V detailu se zobrazují jen prodeje u
					vybraného brokera.
				</p>
			)}
			{items.length === 0 ? (
				<Empty>Výběru neodpovídají žádné prodeje.</Empty>
			) : (
				<>
					<div
						className={cn(
							columns,
							'border-b px-2 pb-2 text-xs font-medium text-muted-foreground',
						)}
					>
						<span className="text-left">Společnost</span>
						<span className="hidden xl:block">Náklady</span>
						<span className="hidden xl:block">Prodáno za</span>
						<span>Zisk z prodejů</span>
						<span>Dividendy</span>
						<span>{data.year === null ? 'Výsledek' : 'Výnos'}</span>
					</div>
					<div className="divide-y">
						{items.map((item) => (
							<details key={item.stock.id} className="group">
								<summary
									className={cn(
										columns,
										'cursor-pointer list-none rounded-lg px-2 py-3 text-sm font-medium tabular-nums hover:bg-muted/50 group-open:bg-accent [&::-webkit-details-marker]:hidden',
									)}
								>
									<span className="text-left">
										<span
											className="block truncate font-semibold"
											title={item.stock.name}
										>
											{item.stock.name}
										</span>
										<span className="mt-1 block text-xs text-muted-foreground">
											{item.stock.ticker} · {item.pieces} ks
										</span>
									</span>
									<span className="hidden xl:block">
										{money(item.totals.cost)}
									</span>
									<span className="hidden xl:block">
										{money(item.totals.proceeds)}
									</span>
									<span className={tone(item.totals.gain)}>
										{change(item.totals.gain)}
									</span>
									<span>{money(item.totals.dividends)}</span>
									<span
										className={cn('font-semibold', tone(item.totals.result))}
									>
										{data.year === null && (
											<span className="block">
												{change(item.totals.result)}
											</span>
										)}
										<span className={data.year === null ? 'text-xs' : ''}>
											{percent(item.totals.returnPercent)}
										</span>
									</span>
									<ChevronDown
										className="size-4 text-muted-foreground group-open:rotate-180"
										aria-hidden="true"
									/>
								</summary>
								<SaleDetail holding={item} broker={broker} />
							</details>
						))}
					</div>
				</>
			)}
		</Panel>
	);
}

function SaleDetail({
	holding,
	broker,
}: {
	holding: ClosedHolding;
	broker: string;
}) {
	const sales = holding.sales
		.filter((s) => !broker || broker === s.broker)
		.sort((a, b) => b.saleDate.localeCompare(a.saleDate));
	return (
		<div className="space-y-2 py-3">
			<div className="flex justify-end">
				<ResearchButton stock={holding.stock} />
			</div>
			{sales.map((sale) => (
				<article
					key={sale.id}
					className="rounded-xl border bg-muted/25 p-4 text-xs tabular-nums"
				>
					<div className="flex flex-wrap items-center justify-between gap-2">
						<h3 className="text-sm font-semibold">
							{holding.stock.ticker} · {sale.pieces} ks{' '}
							{sale.broker && ' · ' + sale.broker}
						</h3>
						<span className="text-muted-foreground">
							Doba držení {duration.format(sale.holdingDays)}
						</span>
						<strong
							className={cn('rounded-md px-2 py-1 text-sm', tint(sale.gainCzk))}
						>
							{change(sale.gainCzk)}
						</strong>
					</div>
					<div className="mt-3 grid grid-cols-2 gap-5">
						{[
							{
								title: 'Nákup',
								day: sale.purchaseDate,
								price: sale.purchasePrice,
								amount: sale.brokerCost,
								czk: sale.costCzk,
							},
							{
								title: 'Prodej',
								day: sale.saleDate,
								price: sale.salePrice,
								amount: sale.brokerProceeds,
								czk: sale.proceedsCzk,
							},
						].map(({ title, day, price, amount, czk }) => (
							<dl key={title} className="space-y-2">
								<div className="flex justify-between border-b pb-2 font-semibold">
									<dt>{title}</dt>
									<dd>{date(day)}</dd>
								</div>
								<div className="flex justify-between">
									<dt className="text-muted-foreground">Cena za kus</dt>
									<dd>{money(price, holding.currency, 2)}</dd>
								</div>
								<div className="flex justify-between">
									<dt className="text-muted-foreground">U brokera</dt>
									<dd>{money(amount, sale.brokerCurrency, 2)}</dd>
								</div>
								<div className="flex justify-between font-semibold">
									<dt>V korunách</dt>
									<dd>{money(czk, 'CZK', 2)}</dd>
								</div>
							</dl>
						))}
					</div>
				</article>
			))}
		</div>
	);
}
