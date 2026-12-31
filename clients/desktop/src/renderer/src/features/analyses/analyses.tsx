import { useCallback, useMemo, useRef, useState } from 'react';
import {
	BrainCircuit,
	ChevronDown,
	ChevronRight,
	Clock3,
	History,
} from 'lucide-react';
import type {
	AnalysisDetail,
	AnalysisHeader,
	AnalysisType,
} from '../../../../shared/analyses';
import { Card } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { dateTime } from '../dashboard/format';
import { DataIssue, Empty, Segments } from '../dashboard/section';
import { ReportLayout } from '../reports/report-layout';
import { ReportPager } from '../reports/report-pager';
import { useResource } from '../reports/use-report';
import { AnalysisSections } from '../research/research-results';
import { Companies } from './companies';

const scopes = [
	{ value: 'all', label: 'Vše' },
	{ value: 'portfolio', label: 'Portfolio' },
	{ value: 'watchlist', label: 'Watchlist' },
	{ value: 'market', label: 'Trhy' },
	{ value: 'daily_brief', label: 'Denní přehled' },
	{ value: 'single_stock', label: 'Jedna akcie' },
] as const;

export default function Analyses() {
	const [query, setQuery] = useState('');
	const [search, setSearch] = useState('');
	const [page, setPage] = useState(1);
	const [type, setType] = useState<AnalysisType>('all');
	const [selected, setSelected] = useState<string | null>(null);
	const controls = useRef<HTMLDivElement>(null);
	const history = useResource(
		useCallback(
			() => window.desktop!.reports.aiAnalyses(page, type, search),
			[page, type, search],
		),
	);
	const data = history.view?.data;
	const ready = data?.items.filter((item) => item.processedAt);
	const id = (ready?.find((item) => item.id === selected) ?? ready?.[0])?.id;
	const detail = useResource(
		useMemo(
			() => (id ? () => window.desktop!.reports.aiAnalysis(id) : null),
			[id],
		),
	);
	const result = detail.view?.data;

	function select(next: string | null) {
		setSelected(next);
		controls.current?.scrollIntoView({ block: 'nearest' });
	}

	function changePage(next: number) {
		select(null);
		setPage(next);
	}

	return (
		<ReportLayout
			title="AI analýzy"
			{...history}
			refresh={() => {
				history.refresh();
				if (id) detail.refresh();
			}}
			controls={
				<div ref={controls} className="flex flex-wrap items-center gap-2">
					<form
						className="flex gap-1"
						onSubmit={(e) => {
							e.preventDefault();
							setSearch(query.trim());
							changePage(1);
						}}
					>
						<input
							type="search"
							maxLength={100}
							value={query}
							aria-label="Hledat v historii analýz"
							placeholder="Firma nebo ticker…"
							className="h-9 w-48 rounded-lg border bg-card px-3 text-sm"
							onChange={(e) => {
								setQuery(e.target.value);
								if (!e.target.value) {
									setSearch('');
									changePage(1);
								}
							}}
						/>
						<button
							className="rounded-lg border bg-card px-3 text-sm font-medium hover:bg-muted"
							type="submit"
						>
							Hledat
						</button>
					</form>
					<Segments
						label="Typ analýzy"
						options={scopes}
						value={type}
						onChange={(next) => {
							if (next === type) return;
							setType(next);
							changePage(1);
						}}
					/>
				</div>
			}
		>
			{data &&
				(data.items.length ? (
					<div className="grid grid-cols-[clamp(12.5rem,21vw,17rem)_minmax(0,1fr)] items-start gap-4 xl:gap-5">
						<Card className="sticky top-24 max-h-[calc(100vh-10.5rem)] gap-0 overflow-hidden py-0">
							<h2 className="flex items-center gap-2 border-b px-4 py-3.5 text-sm font-semibold">
								<History
									className="size-4 text-muted-foreground"
									aria-hidden="true"
								/>
								Historie
							</h2>
							<ul className="min-h-0 space-y-0.5 overflow-y-auto overscroll-contain p-1.5">
								{data.items.map((item) => (
									<li key={item.id}>
										<Run item={item} active={item.id === id} select={select} />
									</li>
								))}
							</ul>
							{(page > 1 || data.hasMore) && (
								<div className="flex justify-center border-t p-2.5">
									<ReportPager
										page={page}
										hasMore={data.hasMore}
										onChange={changePage}
									/>
								</div>
							)}
						</Card>
						<div className="min-w-0 space-y-4">
							{!id && (
								<Empty>Analýzy na této stránce čekají na zpracování.</Empty>
							)}
							{detail.loading && !result && (
								<p
									role="status"
									className="animate-pulse rounded-xl border bg-card p-6 text-sm text-muted-foreground"
								>
									Načítám výsledky…
								</p>
							)}
							{detail.view?.issue && (
								<DataIssue
									issue={detail.view.issue}
									stale={!!result}
									section="Výsledek analýzy"
								/>
							)}
							{result && <Result key={result.run.id} data={result} />}
						</div>
					</div>
				) : (
					<>
						<Empty>
							{page > 1
								? 'Na této stránce už nejsou žádné analýzy.'
								: search
									? 'Pro zadanou firmu nebyly nalezeny žádné analýzy.'
									: type === 'all'
										? 'Zatím nemáte žádné uložené AI analýzy. Vytvořit je můžete ve webové aplikaci.'
										: 'Pro vybraný typ nemáte žádné analýzy.'}
						</Empty>
						<ReportPager
							page={page}
							hasMore={data.hasMore}
							onChange={changePage}
						/>
					</>
				))}
		</ReportLayout>
	);
}

function Run({
	item,
	active,
	select,
}: {
	item: AnalysisHeader;
	active: boolean;
	select: (id: string) => void;
}) {
	return (
		<button
			type="button"
			className={cn(
				'flex w-full items-center gap-1 rounded-lg px-3 py-2.5 text-left text-sm transition-colors disabled:text-muted-foreground',
				active
					? 'bg-accent text-accent-foreground'
					: 'enabled:hover:bg-muted/70',
			)}
			aria-pressed={active}
			disabled={!item.processedAt}
			onClick={() => select(item.id)}
		>
			<span className="min-w-0 flex-1">
				<span className="block font-medium [overflow-wrap:anywhere]">
					{item.scope}
				</span>
				<span
					className={cn(
						'mt-1 block text-xs tabular-nums',
						active ? 'text-primary' : 'text-muted-foreground',
					)}
				>
					{dateTime(item.createdAt)}
				</span>
				{item.summary && (
					<span
						className="mt-1 line-clamp-2 text-xs text-muted-foreground"
						title={item.summary}
					>
						{item.summary}
					</span>
				)}
				{!item.processedAt && (
					<span className="mt-1 flex items-center gap-1.5 text-xs">
						<Clock3 className="size-3" aria-hidden="true" />
						Čeká na zpracování
					</span>
				)}
			</span>
			{active && (
				<ChevronRight className="size-4 shrink-0" aria-hidden="true" />
			)}
		</button>
	);
}

function Result({ data }: { data: AnalysisDetail }) {
	const { run, sections, companies } = data;
	const [first, ...more] = sections;
	return (
		<>
			<Card className="gap-4 p-4 xl:p-5">
				<div className="flex items-center gap-3">
					<span className="rounded-xl bg-primary/10 p-2.5 text-primary">
						<BrainCircuit className="size-5" aria-hidden="true" />
					</span>
					<div className="min-w-0">
						<h2 className="text-lg font-semibold tracking-tight [overflow-wrap:anywhere]">
							{run.scope}
						</h2>
						<p className="text-xs leading-5 text-muted-foreground">
							Zpracováno {dateTime(run.processedAt ?? run.createdAt)}
							{run.source &&
								' · ' + (run.source === 'Manual' ? 'Ruční import' : run.source)}
						</p>
					</div>
				</div>
				{first && (
					<div className="border-t pt-4">
						<AnalysisSections sections={[first]} />
					</div>
				)}
				{more.length > 0 && (
					<details className="group" open={!companies.length}>
						<summary className="flex cursor-pointer list-none items-center gap-1.5 text-sm font-medium text-primary">
							<ChevronDown
								aria-hidden="true"
								className="size-4 transition-transform group-open:rotate-180"
							/>
							Další části analýzy ({more.length})
						</summary>
						<div className="pt-4">
							<AnalysisSections sections={more} />
						</div>
					</details>
				)}
			</Card>
			{companies.length > 0 ? (
				<Companies companies={companies} />
			) : (
				!first && (
					<Empty>
						Tato analýza neobsahuje shrnutí ani výsledky společností.
					</Empty>
				)
			)}
		</>
	);
}
