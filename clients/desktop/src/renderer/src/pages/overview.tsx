import { ConnectAccount } from '@/components/account-card';
import { useSession } from '@/lib/session';
import { Dashboard } from '@/features/dashboard/dashboard';

export function OverviewPage() {
	const { state } = useSession();
	if (state?.status === 'signed-in' && state.user)
		return <Dashboard key={state.connection.serverUrl + ':' + state.user.id} />;
	return <ConnectAccount title="Vítejte v My Portfolio." />;
}
