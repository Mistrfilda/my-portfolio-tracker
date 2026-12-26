import { useRef, useState } from 'react';
import { LoaderCircle, RefreshCw } from 'lucide-react';
import { useLocation } from 'react-router';
import { Button } from '@/components/ui/button';
import { useSession } from '@/lib/session';
import { dateTime } from '../dashboard/format';
import { DataIssue, Empty } from '../dashboard/section';
import { Totals } from '../dashboard/totals';
import { filterHoldings, type StockSort } from './filter';
import { HoldingDetail } from './holding-detail';
import { HoldingsTable } from './holdings-table';
import { useStocks } from './use-stocks';

export function Stocks() {
	const { view, loading, refresh } = useStocks();
	const { state } = useSession();
	const location = useLocation();
	// A link from a previous session must not preselect a holding on another account.
	const [linkedId] = useState(() =>
		location.state === state?.revision
			? new URLSearchParams(location.search).get('stock')
			: null,
	);
	const [query, setQuery] = useState<string | null>(null);
	const [currency, setCurrency] = useState('');
	const [sort, setSort] = useState<StockSort>('value-desc');
	const [selectedId, setSelectedId] = useState(linkedId);
	const detailRef = useRef<HTMLDivElement>(null);
	const portfolio = view?.data;
	const items = portfolio?.items ?? [];
	const search =
		query ??
		items.find((item) => item.stock.id === linkedId)?.stock.ticker ??
		'';
	const filtered = filterHoldings(items, search, currency, sort);
	const selected =
		filtered.find((item) => item.stock.id === selectedId) ?? filtered[0];
	return (
		<div className="mx-auto max-w-7xl space-y-4 pb-4">
			<div className="flex flex-wrap items-center justify-between gap-4">
				<div>
					<h1 className="text-2xl font-semibold tracking-tight">
						Akcie a pozice
					</h1>
					{portfolio && (
						<p className="mt-1 text-xs text-muted-foreground">
							Přehled sestaven {dateTime(portfolio.generatedAt)} · Aktuálnost
							cen najdete u jednotlivých akcií.
						</p>
					)}
				</div>
				<Button
					variant="outline"
					size="sm"
					disabled={loading}
					onClick={refresh}
				>
					<RefreshCw
						aria-hidden="true"
						className={loading ? 'animate-spin' : ''}
					/>
					{loading ? 'Načítání…' : 'Obnovit'}
				</Button>
			</div>
			{loading && (
				<p
					role="status"
					className="flex items-center gap-2 text-sm text-muted-foreground"
				>
					<LoaderCircle className="size-4 animate-spin" aria-hidden="true" />
					{view ? 'Obnovuji akcie a pozice…' : 'Načítám akcie a pozice…'}
				</p>
			)}
			{!view && (
				<div
					aria-hidden="true"
					className="h-72 animate-pulse rounded-xl border bg-card"
				/>
			)}
			{view?.issue && (
				<DataIssue issue={view.issue} stale={portfolio != null} />
			)}
			{portfolio && (
				<>
					<Totals
						total={portfolio.total}
						holdings={
							'Společnosti ' +
							items.length +
							' · Pozice ' +
							items.reduce((count, item) => count + item.positions.length, 0)
						}
					/>
					{items.length === 0 ? (
						<Empty>Zatím nemáte žádné otevřené akciové pozice.</Empty>
					) : (
						<>
							<HoldingsTable
								items={items}
								filtered={filtered}
								query={search}
								setQuery={setQuery}
								currency={currency}
								setCurrency={setCurrency}
								sort={sort}
								setSort={setSort}
								selected={selected}
								onSelect={(item) => {
									setSelectedId(item.stock.id);
									detailRef.current?.scrollIntoView({
										behavior: 'smooth',
										block: 'start',
									});
								}}
							/>
							{selected && (
								<div
									id="holding-detail"
									ref={detailRef}
									className="scroll-mt-6"
								>
									<HoldingDetail holding={selected} />
								</div>
							)}
						</>
					)}
				</>
			)}
		</div>
	);
}
