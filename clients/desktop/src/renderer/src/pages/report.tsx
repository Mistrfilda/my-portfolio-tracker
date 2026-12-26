import { lazy, Suspense } from 'react';
import { AccountCard } from '@/components/account-card';
import { ClosedPositions } from '@/features/reports/closed-positions';
import { DividendCenter } from '@/features/reports/dividend-center';
import { Watchlist } from '@/features/research/watchlist';
import { Valuations } from '@/features/research/valuations';
import { useSession } from '@/lib/session';

const pages = {
	statistics: {
		title: 'Statistiky portfolia',
		Report: lazy(() => import('@/features/statistics/statistics')),
	},
	plans: {
		title: 'AI investiční plány',
		Report: lazy(() => import('@/features/plans/plans')),
	},
	crypto: {
		title: 'Kryptoměny',
		Report: lazy(() => import('@/features/assets/crypto')),
	},
	portu: {
		title: 'Portu',
		Report: lazy(() => import('@/features/assets/portu')),
	},
	goals: {
		title: 'Cíle portfolia',
		Report: lazy(() => import('@/features/assets/goals')),
	},
	closed: { title: 'Uzavřené pozice', Report: ClosedPositions },
	dividends: { title: 'Dividendové centrum', Report: DividendCenter },
	watchlist: { title: 'Watchlist', Report: Watchlist },
	valuations: { title: 'Valuace akcií', Report: Valuations },
};

export function ReportPage({ kind }: { kind: keyof typeof pages }) {
	const { state } = useSession();
	const { title, Report } = pages[kind];
	if (state?.status === 'signed-in' && state.user) {
		return (
			<Suspense
				fallback={
					<p role="status" className="text-sm text-muted-foreground">
						Načítám přehled…
					</p>
				}
			>
				<Report key={state.connection.serverUrl + ':' + state.user.id} />
			</Suspense>
		);
	}
	return (
		<div className="mx-auto max-w-4xl space-y-6">
			<h1 className="text-3xl font-semibold tracking-tight">{title}</h1>
			<p className="text-sm text-muted-foreground">
				Pro zobrazení osobních údajů portfolia připojte účet.
			</p>
			<AccountCard />
		</div>
	);
}
