import { useRef, useState } from 'react';
import { ChevronRight, Target } from 'lucide-react';
import type {
	ResearchQuote,
	StockWatchlist,
	WatchlistEntry,
} from '../../../../shared/research';
import { Button } from '@/components/ui/button';
import { dateTime, percent, tint } from '../dashboard/format';
import { Empty, Panel, Segments } from '../dashboard/section';
import { ReportLayout, ReportSearch } from '../reports/report-layout';
import { useResource } from '../reports/use-report';
import { matches, price, targetChange } from './format';
import { ResearchButton } from './research-dialog';

const load = () => window.desktop!.reports.watchlist();

export function Watchlist() {
	const report = useResource(load);
	const data = report.view?.data;
	const [search, setSearch] = useState('');
	const [tab, setTab] = useState<'personal' | 'catalog'>('personal');
	const catalog = data?.catalog.filter((q) => matches(q.stock, search)) ?? [];
	return (
		<ReportLayout
			title="Watchlist"
			{...report}
			controls={
				<>
					<Segments
						label="Typ watchlistu"
						value={tab}
						onChange={setTab}
						options={[
							{
								value: 'personal',
								label: 'Můj seznam' + (data ? ' · ' + data.items.length : ''),
							},
							{
								value: 'catalog',
								label:
									'Sdílený seznam' + (data ? ' · ' + data.catalog.length : ''),
							},
						]}
					/>
					<ReportSearch value={search} onChange={setSearch} />
				</>
			}
		>
			{data &&
				(tab === 'personal' ? (
					<Personal data={data} search={search} />
				) : (
					<Panel
						title="Sledované akcie"
						description="Akcie označené ke sledování ve společném katalogu."
					>
						{catalog.length ? (
							<div className="divide-y">
								{catalog.map((q) => (
									<ResearchButton key={q.stock.id} stock={q.stock}>
										<span className="grid grow grid-cols-[minmax(0,1fr)_auto_auto] items-center gap-6">
											<span className="truncate font-medium">
												{q.stock.name}
												<span className="mt-1 block text-xs text-muted-foreground">
													{q.stock.ticker} · {q.exchange}
												</span>
											</span>
											<span className="text-right font-semibold tabular-nums">
												{price(q.price, q.currency)}
												<span className="mt-1 block text-xs font-normal text-muted-foreground">
													{q.pricedAt
														? dateTime(q.pricedAt)
														: 'Bez aktuální ceny'}
												</span>
											</span>
											<ChevronRight
												className="size-4 text-muted-foreground"
												aria-hidden="true"
											/>
										</span>
									</ResearchButton>
								))}
							</div>
						) : (
							<Empty>
								{data.catalog.length
									? 'Hledání neodpovídá žádná akcie.'
									: 'Ve sdíleném seznamu nejsou žádné akcie.'}
							</Empty>
						)}
					</Panel>
				))}
		</ReportLayout>
	);
}

function Personal({ data, search }: { data: StockWatchlist; search: string }) {
	const [selected, setSelected] = useState('');
	const selector = useRef<HTMLSelectElement>(null);
	const items = data.items.filter((item) => matches(item, search));
	const targets = items.filter(
		(item) => item.target !== null && item.currency !== null,
	);
	const entry = targets.find((item) => item.id === selected) ?? targets[0];
	if (!items.length)
		return (
			<Empty>
				{data.items.length
					? 'Hledání neodpovídá žádný titul.'
					: 'Váš watchlist je prázdný. Tituly a vstupní ceny můžete přidat na webu.'}
			</Empty>
		);
	return (
		<>
			{entry && (
				<Panel
					title="Porovnat vstupní cenu"
					actions={
						<select
							className="max-w-72 rounded-lg border bg-card px-3 py-2 text-sm"
							aria-label="Titul s cílovou cenou"
							ref={selector}
							value={entry.id}
							onChange={(e) => setSelected(e.target.value)}
						>
							{targets.map((item) => (
								<option key={item.id} value={item.id}>
									{item.ticker} · {item.name}
								</option>
							))}
						</select>
					}
				>
					<Comparison key={data.generatedAt + entry.id} entry={entry} />
				</Panel>
			)}
			<Panel
				title="Osobní watchlist"
				caption={items.length + ' / ' + data.items.length}
				description="Změna k cíli ukazuje, o kolik se musí kurz změnit, aby dosáhl vstupní ceny."
			>
				<div className="divide-y">
					{items.map((item) => (
						<div
							key={item.id}
							className="grid grid-cols-[minmax(0,1fr)_minmax(0,1.8fr)] items-center gap-4 py-3 text-sm first:pt-0 last:pb-0"
						>
							<div className="min-w-0">
								<p className="truncate font-medium" title={item.name}>
									{item.name}
								</p>
								<p className="mt-1 text-xs text-muted-foreground">
									{item.ticker} ·{' '}
									{item.target !== null && item.currency
										? 'Cíl ' + price(item.target, item.currency)
										: 'Bez cílové ceny'}
								</p>
							</div>
							<div>
								{item.quotes.length ? (
									item.quotes.map((q) => (
										<QuoteRow key={q.stock.id} entry={item} quote={q} />
									))
								) : (
									<div className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
										Bez odpovídajícího kurzu
										{item.target !== null && item.currency && (
											<Button
												variant="outline"
												size="sm"
												onClick={() => {
													setSelected(item.id);
													selector.current?.scrollIntoView({ block: 'center' });
													selector.current?.focus();
												}}
											>
												Porovnat ručně
											</Button>
										)}
									</div>
								)}
							</div>
						</div>
					))}
				</div>
			</Panel>
		</>
	);
}

function QuoteRow({
	entry,
	quote,
}: {
	entry: WatchlistEntry;
	quote: ResearchQuote;
}) {
	const change =
		entry.currency === quote.currency
			? targetChange(entry.target, quote.price)
			: null;
	return (
		<ResearchButton stock={quote.stock}>
			<span className="sr-only">Detail akcie {quote.stock.name}</span>
			<span className="grid w-full grid-cols-[auto_1fr_6rem_auto] items-center gap-3 text-right tabular-nums">
				<span className="text-xs text-muted-foreground">{quote.exchange}</span>
				<span className="font-medium">
					{price(quote.price, quote.currency)}
					<span className="mt-1 block text-xs font-normal text-muted-foreground">
						{quote.pricedAt && dateTime(quote.pricedAt)}
					</span>
				</span>
				<span
					className={
						'justify-self-end rounded-md px-2 py-1 text-xs font-semibold ' +
						tint(change)
					}
				>
					{percent(change)}
				</span>
				<ChevronRight
					aria-hidden="true"
					className="size-4 text-muted-foreground"
				/>
			</span>
		</ResearchButton>
	);
}

function Comparison({ entry }: { entry: WatchlistEntry }) {
	const [input, setInput] = useState<string | null>(null);
	const auto = entry.quotes.length === 1 ? entry.quotes[0] : undefined;
	const value = input ?? auto?.price?.toString() ?? '';
	const current = /^\d+(?:[.,]\d+)?$/.test(value.trim())
		? Number(value.trim().replace(',', '.'))
		: null;
	const change = targetChange(entry.target, current);
	return (
		<div className="rounded-xl border border-primary/15 bg-primary/5 p-4 text-xs text-muted-foreground">
			<div className="grid grid-cols-3 items-center gap-6">
				<div>
					<p className="flex items-center gap-2">
						<Target className="size-4 text-primary" aria-hidden="true" />
						Vstupní cena · {entry.ticker}
					</p>
					<p className="mt-2 text-xl font-semibold tabular-nums text-foreground">
						{price(entry.target, entry.currency)}
					</p>
				</div>
				<label>
					Aktuální kurz v {entry.currency}
					<input
						className="mt-1.5 block h-9 w-full rounded-lg border bg-card px-3 text-sm font-medium text-foreground"
						inputMode="decimal"
						placeholder="Zadejte kurz"
						value={value}
						onChange={(e) => setInput(e.target.value)}
						aria-invalid={!!value && change === null}
					/>
				</label>
				<div className="text-right">
					Změna k cíli
					<p
						aria-live="polite"
						className="mt-2 text-xl font-semibold tabular-nums text-foreground"
					>
						{percent(change)}
					</p>
				</div>
			</div>
			<div className="mt-3 flex flex-wrap items-center gap-2">
				{entry.quotes.length > 1 && <span>Vyberte burzu</span>}
				{entry.quotes.map((q) => (
					<Button
						variant="outline"
						size="xs"
						key={q.stock.id}
						onClick={() => setInput(String(q.price))}
					>
						Použít {q.exchange} · {price(q.price, q.currency)}
					</Button>
				))}
				<span>
					{value && change === null
						? 'Zadejte kladnou cenu.'
						: 'Ručně zadaný kurz se neukládá.'}
				</span>
			</div>
		</div>
	);
}
