import { lazy, Suspense } from 'react';
import { ConnectAccount } from '@/components/account-card';
import { PageHeader } from '@/components/page-header';
import { ClosedPositions } from '@/features/reports/closed-positions';
import { DividendCenter } from '@/features/reports/dividend-center';
import { Watchlist } from '@/features/research/watchlist';
import { Valuations } from '@/features/research/valuations';
import { useSession } from '@/lib/session';

const pages = {
	notifications: {
		title: 'Centrum oznámení',
		Report: lazy(() => import('@/features/reports/notifications')),
	},
	expenses: {
		title: 'Přehled výdajů',
		Report: lazy(() => import('@/features/finance/expenses')),
	},
	workIncome: {
		title: 'Příjmy z práce',
		Report: lazy(() => import('@/features/finance/work-income')),
	},
	workReports: {
		title: 'Pracovní přehledy',
		Report: lazy(() => import('@/features/finance/work-reports')),
	},
	independence: {
		title: 'Finanční nezávislost',
		Report: lazy(() => import('@/features/finance/independence')),
	},
	taxes: {
		title: 'Daně a odvody',
		Report: lazy(() => import('@/features/finance/taxes')),
	},
	statistics: {
		title: 'Statistiky portfolia',
		Report: lazy(() => import('@/features/statistics/statistics')),
	},
	systemOverview: {
		title: 'Systémové informace',
		Report: lazy(() => import('@/features/reports/system-overview')),
	},
	analyses: {
		title: 'AI analýzy',
		Report: lazy(() => import('@/features/analyses/analyses')),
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
			<Suspense fallback={<PageHeader title={title} loading />}>
				<Report key={state.connection.serverUrl + ':' + state.user.id} />
			</Suspense>
		);
	}
	return <ConnectAccount title={title} />;
}
