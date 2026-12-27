import { useRef, useState } from 'react';
import { LoaderCircle, Plus } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { OrderDialog, type Lot } from './order-dialog';
import { useLocation } from 'react-router';
import { PageHeader } from '@/components/page-header';
import { useSession } from '@/lib/session';
import { DataIssue, Empty } from '../dashboard/section';
import { Totals } from '../dashboard/totals';
import { filterHoldings, type StockSort } from './filter';
import { HoldingDetail } from './holding-detail';
import { HoldingsTable } from './holdings-table';
import { useStocks } from './use-stocks';

export default function Stocks() {
	const { view, loading, refresh } = useStocks();
	const [editing, setEditing] = useState<Lot | 'purchase' | null>(null);
	const [notice, setNotice] = useState('');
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
			<PageHeader
				title="Akcie a pozice"
				generatedAt={portfolio?.generatedAt}
				note="Čas aktualizace ceny najdete u každé akcie."
				loading={loading}
				refresh={refresh}
				actions={
					<Button
						size="sm"
						onClick={() => {
							setNotice('');
							setEditing('purchase');
						}}
					>
						<Plus aria-hidden="true" />
						Přidat pozici
					</Button>
				}
			/>
			{editing && (
				<OrderDialog
					lot={editing === 'purchase' ? undefined : editing}
					refresh={refresh}
					onClose={() => setEditing(null)}
					onSaved={(id) => {
						setNotice(
							editing === 'purchase'
								? 'Nákup byl uložen.'
								: 'Pozice byla uzavřena.',
						);
						if (editing === 'purchase') {
							setQuery('');
							setCurrency('');
							setSelectedId(id);
						}
						setEditing(null);
						refresh();
					}}
				/>
			)}
			{notice && (
				<p role="status" className="text-sm font-medium text-positive">
					{notice}
				</p>
			)}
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
									<HoldingDetail
										holding={selected}
										disabled={loading || !!view?.issue}
										onSale={(position) => {
											setNotice('');
											setEditing({ position, stock: selected.stock });
										}}
									/>
								</div>
							)}
						</>
					)}
				</>
			)}
		</div>
	);
}
