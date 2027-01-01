import { LoaderCircle } from 'lucide-react';
import { lazy, Suspense } from 'react';
import { PageHeader } from '@/components/page-header';
import { cn } from '@/lib/utils';
import { AssetAllocation } from './asset-allocation';
import { RecentDividends } from './dividends';
import { ExchangeRates } from './market';
import { Performance } from './performance';
import { PortfolioSummary } from './portfolio-summary';
import { DataIssue } from './section';
import { dateTime, date } from './format';
import { Totals } from './totals';
import { useDashboard } from './use-dashboard';

const History = lazy(() => import('./history'));
const PortfolioGoals = lazy(() => import('./goals'));

export function Dashboard() {
	const { view, loading, refresh } = useDashboard();
	const summary = view?.summary.data;
	const history = view?.history.data;
	const prices = summary?.priceDownloads;
	const hasHistory = history && history.ranges.length > 0;
	return (
		<div className="@container/dashboard mx-auto max-w-7xl space-y-4 pb-4">
			<PageHeader
				title="Přehled portfolia"
				generatedAt={summary?.generatedAt}
				note="Ceny mohou pocházet z různých okamžiků."
				loading={loading}
				refresh={refresh}
			/>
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
			{prices && (
				<div className="flex flex-wrap gap-x-5 gap-y-1 text-xs text-muted-foreground">
					<strong>Poslední stažení cen</strong>
					{(['stocks', 'crypto'] as const).map((key) => {
						const times = prices[key];
						return (
							<span
								key={key}
								title={
									times.oldest
										? 'Nejstarší stažení · ' + dateTime(times.oldest)
										: undefined
								}
							>
								{key === 'stocks' ? 'Akcie' : 'Krypto'}{' '}
								<b className="font-medium text-foreground">
									{times.latest ? dateTime(times.latest) : '—'}
								</b>
								{times.missing > 0 && (
									<span className="text-warning">
										{' '}
										({times.missing} bez data)
									</span>
								)}
							</span>
						);
					})}
					<span>Poslední zápis Portu · {date(prices.portu)}</span>
					{summary?.performance?.to && (
						<span>TWR k {date(summary.performance.to)}</span>
					)}
				</div>
			)}
			{summary && <Totals total={summary.total} history={history} />}
			<div
				className={cn(
					'grid gap-4 empty:hidden',
					hasHistory &&
						'@min-[900px]/dashboard:has-aria-expanded:grid-cols-[minmax(0,1fr)_minmax(18rem,30%)]',
				)}
			>
				{hasHistory && (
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
				{summary && <AssetAllocation summary={summary} />}
			</div>
			{view && (
				<Suspense
					fallback={
						<div
							className="h-52 animate-pulse rounded-2xl bg-card"
							aria-label="Načítám cíle"
						/>
					}
				>
					<PortfolioGoals
						section={view.goals}
						today={summary?.generatedAt.slice(0, 10)}
					/>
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
