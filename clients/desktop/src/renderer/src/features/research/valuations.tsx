import { useState, type ReactNode } from 'react';
import { FundamentalsTable } from './fundamentals';
import { ChevronRight, Scale, Sparkles, TrendingUp } from 'lucide-react';
import type { Valuation } from '../../../../shared/research';
import { cn } from '@/lib/utils';
import { dateTime, percent, tint } from '../dashboard/format';
import { Empty, Panel, Segments } from '../dashboard/section';
import { Metric } from '../dashboard/totals';
import { ReportLayout, ReportSearch } from '../reports/report-layout';
import { useResource } from '../reports/use-report';
import {
	compareValuations,
	estimate,
	matches,
	price,
	statuses,
} from './format';
import { ResearchButton } from './research-dialog';

const load = () => window.desktop!.reports.valuations();
const filters = [
	{ value: 'all', label: 'Vše' },
	{ value: 'undervalued', label: 'Podhodnocené' },
	{ value: 'fair', label: 'Férové' },
	{ value: 'overvalued', label: 'Nadhodnocené' },
	{ value: 'ai', label: 'S odhadem AI' },
] as const;
const columns =
	'grid w-full items-center gap-3 text-right grid-cols-[minmax(0,1.65fr)_1fr_1fr_1fr_16px] min-[1180px]:grid-cols-[minmax(0,1.75fr)_repeat(5,minmax(0,1fr))_1.15fr_16px]';

export function Valuations() {
	const [view, setView] = useState<'prices' | 'fundamentals'>('prices');
	const tabs = (
		<Segments
			label="Pohled na valuace"
			options={[
				{ value: 'prices', label: 'Ocenění' },
				{ value: 'fundamentals', label: 'Fundamenty' },
			]}
			value={view}
			onChange={setView}
		/>
	);
	return view === 'fundamentals' ? (
		<FundamentalsTable tabs={tabs} />
	) : (
		<Prices tabs={tabs} />
	);
}

function Prices({ tabs }: { tabs: ReactNode }) {
	const report = useResource(load);
	const data = report.view?.data;
	const [search, setSearch] = useState('');
	const [status, setStatus] =
		useState<(typeof filters)[number]['value']>('all');
	const [order, setOrder] = useState('highest');
	const items = data?.items ?? [];
	const rows = items
		.filter(
			(row) =>
				matches(row.quote.stock, search) &&
				(status === 'all' ||
					(status === 'ai' ? !!row.ai : row.status === status)),
		)
		.sort((a, b) => compareValuations(a, b, order));
	return (
		<ReportLayout
			title="Valuace akcií"
			{...report}
			controls={
				<>
					{tabs}
					<Segments
						label="Filtr ocenění"
						options={filters}
						value={status}
						onChange={setStatus}
					/>
					<div className="min-w-36 max-w-52 flex-1">
						<ReportSearch value={search} onChange={setSearch} />
					</div>
				</>
			}
		>
			{data &&
				(items.length ? (
					<>
						<div className="grid grid-cols-3 gap-3">
							<Metric
								icon={Scale}
								label="S férovou cenou"
								value={
									items.filter((row) => row.fairPrice !== null).length +
									' / ' +
									items.length
								}
								caption="Akcie s aktivní valuací"
							/>
							<Metric
								icon={TrendingUp}
								label="Podhodnocené"
								value={String(
									items.filter((row) => row.status === 'undervalued').length,
								)}
								color="text-positive"
								iconColor={tint(1)}
								caption="Podle férové ceny"
							/>
							<Metric
								icon={Sparkles}
								label="Odhad AI"
								value={String(items.filter((row) => row.ai).length)}
								caption="Z vašich uložených analýz"
							/>
						</div>
						<Panel
							title="Porovnání cen"
							caption={rows.length + ' / ' + items.length}
							actions={
								<select
									className="rounded-lg border bg-card px-3 py-2 text-sm"
									aria-label="Řazení valuací"
									value={order}
									onChange={(e) => setOrder(e.target.value)}
								>
									<option value="highest">Nejvyšší rezerva</option>
									<option value="lowest">Nejnižší rezerva</option>
									<option value="safety">Bezpečnost dividend</option>
									<option value="name">Společnost A–Z</option>
								</select>
							}
							description="Rezerva vyjadřuje změnu z aktuální na férovou cenu."
						>
							{rows.length ? (
								<div className="divide-y">
									<div
										aria-hidden="true"
										className={cn(
											columns,
											'px-2 pb-3 text-xs font-medium text-muted-foreground',
										)}
									>
										<span className="text-left">Společnost</span>
										<span>Aktuální</span>
										<span className="hidden min-[1180px]:block">Konsenzus</span>
										<span className="hidden min-[1180px]:block">Analytici</span>
										<span className="hidden min-[1180px]:block">AI</span>
										<span>Férová</span>
										<span>Rezerva</span>
									</div>
									{rows.map((row) => (
										<ValuationRow
											key={row.quote.stock.id}
											row={row}
											showSafety={order === 'safety'}
										/>
									))}
								</div>
							) : (
								<Empty>Žádné akcie neodpovídají výběru.</Empty>
							)}
						</Panel>
					</>
				) : (
					<Empty>V katalogu nejsou akcie se zapnutou valuací.</Empty>
				))}
		</ReportLayout>
	);
}

function ValuationRow({
	row,
	showSafety,
}: {
	row: Valuation;
	showSafety: boolean;
}) {
	const { quote } = row;
	return (
		<ResearchButton stock={quote.stock} tab="models">
			<span className={cn(columns, 'tabular-nums')}>
				<span className="min-w-0 text-left">
					<span
						className="block truncate font-semibold"
						title={quote.stock.name}
					>
						{quote.stock.name}
					</span>
					<span className="mt-1 block truncate text-xs text-muted-foreground">
						{quote.stock.ticker} · {quote.exchange}
					</span>
					{showSafety && (
						<span className="mt-1 block text-xs text-primary">
							Dividenda · {row.dividendScore} / 100 · {row.dividendStatus}
						</span>
					)}
				</span>
				<span title={quote.pricedAt ? dateTime(quote.pricedAt) : undefined}>
					{price(quote.price, quote.currency)}
				</span>
				<span className="hidden min-[1180px]:block">
					{estimate(row.consensus)}
					<span className="mt-1 block text-xs text-muted-foreground">
						{row.validModels} / {row.totalModels}
					</span>
				</span>
				<span className="hidden min-[1180px]:block">
					{estimate(row.analysts)}
				</span>
				<span className="hidden min-[1180px]:block">{estimate(row.ai)}</span>
				<span className="font-semibold">
					{price(row.fairPrice, quote.currency)}
				</span>
				<span>
					<span
						className={
							'rounded-md px-2 py-1 text-xs font-semibold ' +
							tint(row.marginPercent)
						}
					>
						{percent(row.marginPercent)}
					</span>
					<span className="mt-1 block text-xs text-muted-foreground">
						{statuses[row.status]}
					</span>
				</span>
				<ChevronRight
					className="size-4 text-muted-foreground"
					aria-hidden="true"
				/>
				<span className="col-span-full flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground min-[1180px]:hidden">
					<span>Konsenzus · {estimate(row.consensus)}</span>
					<span>Analytici · {estimate(row.analysts)}</span>
					<span>AI · {estimate(row.ai)}</span>
				</span>
			</span>
		</ResearchButton>
	);
}
