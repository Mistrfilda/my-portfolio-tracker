import { LoaderCircle, RefreshCw } from 'lucide-react';
import { lazy, Suspense } from 'react';
import { Button } from '@/components/ui/button';
import { RecentDividends } from './dividends';
import { dateTime } from './format';
import { PortfolioGoals } from './goals';
import { ExchangeRates } from './market';
import { Performance } from './performance';
import { PortfolioSummary } from './portfolio-summary';
import { DataIssue } from './section';
import { Totals } from './totals';
import { useDashboard } from './use-dashboard';

const History = lazy(() => import('./history'));

export function Dashboard() {
	const { view, loading, refresh } = useDashboard();
	const summary = view?.summary.data;
	const history = view?.history.data;
	return (
		<div className="mx-auto max-w-7xl space-y-4 pb-4">
			<div className="flex flex-wrap items-center justify-between gap-4">
				<div>
					<h1 className="text-2xl font-semibold tracking-tight">
						Přehled portfolia
					</h1>
					{summary && (
						<p className="mt-1 text-xs text-muted-foreground">
							Souhrn sestaven {dateTime(summary.generatedAt)} · Ceny mohou
							pocházet z různých okamžiků.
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
						className={loading ? 'animate-spin' : ''}
						aria-hidden="true"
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
					{view ? 'Obnovuji data portfolia…' : 'Načítám vaše portfolio…'}
				</p>
			)}
			{!view && (
				<div aria-hidden="true" className="grid gap-4 xl:grid-cols-2">
					{[0, 1, 2, 3].map((key) => (
						<div
							key={key}
							className="h-52 animate-pulse rounded-xl border bg-card"
						/>
					))}
				</div>
			)}
			{view && (
				<PortfolioGoals
					section={view.goals}
					today={summary?.generatedAt.slice(0, 10)}
				/>
			)}
			{view?.summary.issue && (
				<DataIssue issue={view.summary.issue} stale={summary !== null} />
			)}
			{view?.history.issue && (
				<DataIssue
					issue={view.history.issue}
					stale={history !== null}
					section="Historie portfolia"
				/>
			)}
			{summary && <Totals total={summary.total} history={history} />}
			{history && history.ranges.length > 0 && (
				<Suspense
					fallback={
						<div
							className="h-80 animate-pulse rounded-2xl bg-card"
							aria-label="Načítám graf"
						/>
					}
				>
					<History ranges={history.ranges} />
				</Suspense>
			)}
			{summary && <PortfolioSummary summary={summary} />}
			{view && (
				<>
					<RecentDividends
						section={view.dividends}
						lastYear={view.lastYear}
						dividends={summary?.dividends}
					/>
					<ExchangeRates section={view.rates} />
					{history && <Performance periods={history.periods} />}
				</>
			)}
		</div>
	);
}
