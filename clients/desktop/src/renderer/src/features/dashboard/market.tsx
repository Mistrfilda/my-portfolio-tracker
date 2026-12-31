import {
	ArrowDownRight,
	ArrowUpRight,
	ChevronDown,
	Coins,
	DollarSign,
	Euro,
	Minus,
	PoundSterling,
} from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router';
import type {
	DashboardSummary,
	ExchangeRate,
	StockMover,
} from '../../../../shared/dashboard';
import { cn } from '@/lib/utils';
import { useSession } from '@/lib/session';
import { date, percent, tint } from './format';
import { DataIssue, Empty, Panel, Segments } from './section';
import type { DashboardSection } from './use-dashboard';

function Movers({ title, items }: { title: string; items: StockMover[] }) {
	const { state } = useSession();
	return (
		<details open className="group min-w-0">
			<summary className="flex cursor-pointer list-none items-center justify-between gap-2 text-sm font-semibold">
				{title}
				<ChevronDown
					className="size-4 text-muted-foreground group-open:rotate-180"
					aria-hidden="true"
				/>
			</summary>
			<ul className="mt-2 divide-y">
				{items.map(({ stock, changePercent }) => {
					const Icon =
						changePercent > 0
							? ArrowUpRight
							: changePercent < 0
								? ArrowDownRight
								: Minus;
					return (
						<li key={stock.id}>
							<Link
								to={'/stocks?stock=' + encodeURIComponent(stock.id)}
								state={state?.revision}
								className="flex items-center gap-2.5 py-2.5 text-sm font-medium hover:text-primary"
							>
								<span className="min-w-14 shrink-0 rounded-md bg-muted px-1.5 py-1 text-center text-xs font-semibold">
									{stock.ticker}
								</span>
								<span className="truncate" title={stock.name}>
									{stock.name}
								</span>
								<span
									className={cn(
										'ml-auto flex shrink-0 items-center gap-1 rounded-md px-2 py-1 text-xs font-semibold tabular-nums',
										tint(changePercent),
									)}
								>
									<Icon className="size-3.5" aria-hidden="true" />
									{percent(changePercent)}
								</span>
							</Link>
						</li>
					);
				})}
			</ul>
		</details>
	);
}

export function StockMovers({ summary }: { summary: DashboardSummary }) {
	const [period, setPeriod] = useState<'1' | '7' | '30'>('1');
	const extended = summary.weeklyMovers && summary.monthlyMovers;
	const movers =
		(extended &&
			(period === '7'
				? summary.weeklyMovers
				: period === '30'
					? summary.monthlyMovers
					: null)) ??
		summary.stockMovers;
	const suffix =
		extended && period !== '1' ? 'změna za ' + period + ' dní' : 'denní změna';
	return (
		<div className="mt-5 border-t pt-4">
			{extended && (
				<div className="mb-3 flex justify-end">
					<Segments
						label="Období výkonnosti akcií"
						value={period}
						options={[
							{ value: '1', label: '1 den' },
							{ value: '7', label: '7 dní' },
							{ value: '30', label: '30 dní' },
						]}
						onChange={setPeriod}
					/>
				</div>
			)}
			{!movers.best.length && !movers.worst.length ? (
				<Empty>V portfoliu zatím nejsou otevřené akciové pozice.</Empty>
			) : (
				<>
					<div className="grid gap-6 min-[1050px]:grid-cols-2">
						<Movers title={'Nejlepší ' + suffix} items={movers.best} />
						<Movers title={'Nejhorší ' + suffix} items={movers.worst} />
					</div>
					<p className="mt-2 text-xs leading-5 text-muted-foreground">
						{(!extended || period === '1') &&
							'Oproti předchozímu obchodnímu dni. '}
						Při chybějící cenové historii se zobrazuje 0 %.
					</p>
				</>
			)}
		</div>
	);
}

const rateFormat = new Intl.NumberFormat('cs-CZ', { maximumFractionDigits: 4 });
function Quotes({ items }: { items: ExchangeRate[] }) {
	return (
		<dl className="grid grid-cols-3 gap-3 xl:grid-cols-6">
			{items.map((item) => {
				const Icon =
					item.fromCurrency === 'USD'
						? DollarSign
						: item.fromCurrency === 'EUR'
							? Euro
							: item.fromCurrency === 'GBP'
								? PoundSterling
								: Coins;
				return (
					<div
						key={item.fromCurrency + item.toCurrency}
						className="min-w-0 rounded-xl bg-muted/60 p-3"
					>
						<dt className="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
							<Icon className="size-4 text-primary" aria-hidden="true" />
							{item.fromCurrency} / {item.toCurrency}
						</dt>
						<dd className="mt-1 font-semibold tabular-nums">
							{rateFormat.format(item.rate)}{' '}
							<span className="text-xs font-normal text-muted-foreground">
								{item.toCurrency}
							</span>
						</dd>
						<dd className="mt-1 text-[11px] text-muted-foreground">
							{item.source === 'CNB' ? 'ČNB' : 'ECB'} · {date(item.forDate)}
						</dd>
					</div>
				);
			})}
		</dl>
	);
}

export function ExchangeRates({
	section,
}: {
	section: DashboardSection<ExchangeRate[]>;
}) {
	return (
		<Panel
			title="Měnové kurzy"
			collapsible
			caption="Za jednotku výchozí měny"
			notice={
				section.issue && (
					<DataIssue issue={section.issue} stale={section.data !== null} />
				)
			}
		>
			{section.data && (
				<>
					<Quotes items={section.data.slice(0, 6)} />
					{section.data.length > 6 && (
						<details className="group mt-3">
							<summary className="flex w-fit cursor-pointer list-none items-center gap-1 py-1 text-sm font-semibold text-primary">
								Další měnové páry ({section.data.length - 6})
								<ChevronDown
									className="size-4 group-open:rotate-180"
									aria-hidden="true"
								/>
							</summary>
							<div className="mt-3">
								<Quotes items={section.data.slice(6)} />
							</div>
						</details>
					)}
				</>
			)}
		</Panel>
	);
}
