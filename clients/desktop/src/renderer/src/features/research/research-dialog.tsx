import { lazy, Suspense, useCallback, useState, type ReactNode } from 'react';
import { Dialog } from 'radix-ui';
import { ChartNoAxesCombined, RefreshCw, X } from 'lucide-react';
import type { StockReference } from '../../../../shared/dashboard';
import type { StockResearch } from '../../../../shared/research';
import { Button } from '@/components/ui/button';
import { date, dateTime, percent, tone } from '../dashboard/format';
import { DataIssue, Empty, Panel, Segments } from '../dashboard/section';
import { useResource } from '../reports/use-report';
import { price, statuses } from './format';
import { AnalysisHistory, Models } from './research-results';

const PriceHistory = lazy(() => import('./price-history'));
const tabs = [
	{ value: 'overview', label: 'Přehled' },
	{ value: 'models', label: 'Valuační modely' },
	{ value: 'ai', label: 'AI analýzy' },
] as const;
type Tab = (typeof tabs)[number]['value'];

export function ResearchButton({
	stock,
	tab = 'overview',
	children,
}: {
	stock: StockReference;
	tab?: Tab;
	children?: ReactNode;
}) {
	return (
		<Dialog.Root>
			<Dialog.Trigger asChild>
				{children ? (
					<button
						type="button"
						className="flex w-full items-center rounded-lg px-2 py-3 text-left text-sm hover:bg-muted/60"
					>
						{children}
					</button>
				) : (
					<Button variant="outline" size="sm">
						<ChartNoAxesCombined aria-hidden="true" />
						Detail akcie
					</Button>
				)}
			</Dialog.Trigger>
			<Dialog.Portal>
				<Dialog.Overlay className="fixed inset-0 z-40 grid place-items-center bg-black/45 p-6">
					<Dialog.Content className="flex h-[min(90vh,920px)] w-full max-w-5xl min-w-0 flex-col overflow-hidden rounded-2xl border bg-background shadow-xl">
						<Detail key={stock.id} stock={stock} initial={tab} />
					</Dialog.Content>
				</Dialog.Overlay>
			</Dialog.Portal>
		</Dialog.Root>
	);
}

function Detail({ stock, initial }: { stock: StockReference; initial: Tab }) {
	const [tab, setTab] = useState<Tab>(initial);
	const report = useResource(
		useCallback(() => window.desktop!.reports.research(stock.id), [stock.id]),
	);
	const data = report.view?.data;
	const quote = data?.valuation.quote;
	return (
		<>
			<div className="shrink-0 space-y-4 border-b bg-card px-6 py-5">
				<div className="flex items-start gap-4">
					<div className="min-w-0 flex-1">
						<Dialog.Title className="truncate text-xl font-semibold tracking-tight">
							{quote?.stock.name ?? stock.name}
						</Dialog.Title>
						<Dialog.Description className="mt-1 truncate text-sm text-muted-foreground">
							{[
								quote?.stock.ticker ?? stock.ticker,
								quote?.exchange,
								data?.industry,
								data?.isin,
							]
								.filter(Boolean)
								.join(' · ')}
						</Dialog.Description>
					</div>
					<Button
						variant="outline"
						size="sm"
						disabled={report.loading}
						onClick={report.refresh}
					>
						<RefreshCw
							aria-hidden="true"
							className={report.loading ? 'animate-spin' : ''}
						/>
						Obnovit
					</Button>
					<Dialog.Close asChild>
						<Button
							variant="ghost"
							size="icon-sm"
							aria-label="Zavřít detail akcie"
						>
							<X aria-hidden="true" />
						</Button>
					</Dialog.Close>
				</div>
				<div className="flex items-center justify-between gap-3">
					<Segments
						label="Detail akcie"
						options={tabs}
						value={tab}
						onChange={setTab}
					/>
					{data && (
						<p className="text-sm font-medium">
							{data.pieces
								? 'V portfoliu · ' + data.pieces.toLocaleString('cs-CZ') + ' ks'
								: 'Bez otevřené pozice'}
						</p>
					)}
				</div>
			</div>
			<div key={tab} className="min-h-0 flex-1 space-y-4 overflow-y-auto p-5">
				{report.loading && (
					<p role="status" className="text-sm text-muted-foreground">
						Načítám detail akcie…
					</p>
				)}
				{report.view?.issue && (
					<DataIssue issue={report.view.issue} stale={!!data} />
				)}
				{data && (
					<>
						<Overview data={data} />
						{tab === 'overview' && (
							<>
								<Suspense
									fallback={
										<div className="h-64 animate-pulse rounded-xl bg-muted" />
									}
								>
									<PriceHistory
										research={data}
										currency={data.valuation.quote.currency}
										generatedAt={data.generatedAt}
										history={data.history}
										description={
											'Vývoj ceny akcie v ' + data.valuation.quote.currency
										}
									/>
								</Suspense>
								<Dividends data={data} />
							</>
						)}
						{tab === 'models' && <Models data={data} />}
						{tab === 'ai' && (
							<AnalysisHistory
								key={data.generatedAt}
								analyses={data.analyses}
							/>
						)}
					</>
				)}
			</div>
		</>
	);
}

function Overview({ data }: { data: StockResearch }) {
	const { quote, fairPrice, marginPercent, status, confidence } =
		data.valuation;
	return (
		<dl className="grid grid-cols-3 gap-3 rounded-xl border bg-card p-4 text-xs text-muted-foreground">
			<div>
				<dt>Aktuální cena</dt>
				<dd className="my-1 text-xl font-semibold tabular-nums text-foreground">
					{price(quote.price, quote.currency)}
				</dd>
				<dd>
					{quote.pricedAt ? dateTime(quote.pricedAt) : 'Bez aktuální ceny'}
				</dd>
			</div>
			<div className="border-l pl-5">
				<dt>Férová cena</dt>
				<dd className="my-1 text-xl font-semibold tabular-nums text-foreground">
					{price(fairPrice, quote.currency)}
				</dd>
				<dd>{confidence}</dd>
			</div>
			<div className="border-l pl-5">
				<dt>Rezerva k férové ceně</dt>
				<dd
					className={
						'my-1 text-xl font-semibold tabular-nums ' + tone(marginPercent)
					}
				>
					{percent(marginPercent)}
				</dd>
				<dd>{statuses[status]}</dd>
			</div>
		</dl>
	);
}

function Dividends({ data }: { data: StockResearch }) {
	const { dividendScore, dividendStatus } = data.valuation;
	return (
		<div className="grid items-start gap-4 min-[1000px]:grid-cols-[1.4fr_1fr]">
			<Panel
				title="Dividendy na akcii"
				description="Až osm posledních událostí společnosti podle ex-date."
			>
				{data.dividends.length ? (
					<table className="w-full text-left text-sm tabular-nums">
						<thead className="text-xs text-muted-foreground">
							<tr>
								<th className="pb-2">Ex-date</th>
								<th>Výplata</th>
								<th className="text-right">Hrubá částka</th>
							</tr>
						</thead>
						<tbody className="divide-y">
							{data.dividends.map((d) => (
								<tr key={d.id}>
									<td className="py-2">{date(d.exDate)}</td>
									<td>{date(d.paymentDate)}</td>
									<td className="text-right font-medium">
										{price(d.grossAmountPerShare, d.currency)}
									</td>
								</tr>
							))}
						</tbody>
					</table>
				) : (
					<Empty>Společnost nemá evidované dividendy.</Empty>
				)}
			</Panel>
			<Panel title="Bezpečnost dividend">
				<p className="text-xl font-semibold">
					{dividendScore} / 100{' '}
					<span className="ml-2 text-sm text-muted-foreground">
						{dividendStatus}
					</span>
				</p>
				<ul className="mt-3 list-disc space-y-1.5 pl-4 text-sm text-muted-foreground">
					{data.dividendNotes.map((note) => (
						<li key={note}>{note}</li>
					))}
				</ul>
			</Panel>
		</div>
	);
}
