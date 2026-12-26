import { AccountCard } from '@/components/account-card';
import { ClosedPositions } from '@/features/reports/closed-positions';
import { DividendCenter } from '@/features/reports/dividend-center';
import { useSession } from '@/lib/session';

export function ReportPage({ kind }: { kind: 'closed' | 'dividends' }) {
	const { state } = useSession();
	const closed = kind === 'closed';
	if (state?.status === 'signed-in' && state.user) {
		const Report = closed ? ClosedPositions : DividendCenter;
		return <Report key={state.connection.serverUrl + ':' + state.user.id} />;
	}
	return (
		<div className="mx-auto max-w-4xl space-y-6">
			<h1 className="text-3xl font-semibold tracking-tight">
				{closed ? 'Uzavřené pozice' : 'Dividendové centrum'}
			</h1>
			<p className="text-sm text-muted-foreground">
				Pro zobrazení osobních údajů portfolia připojte účet.
			</p>
			<AccountCard />
		</div>
	);
}
