import { lazy, Suspense } from 'react';
import { ConnectAccount } from '@/components/account-card';
import { PageHeader } from '@/components/page-header';
import { useSession } from '@/lib/session';

const Stocks = lazy(() => import('@/features/stocks/stocks'));

export function StocksPage() {
	const { state } = useSession();
	if (state?.status === 'signed-in' && state.user) {
		return (
			<Suspense fallback={<PageHeader title="Akcie a pozice" loading />}>
				<Stocks key={state.connection.serverUrl + ':' + state.user.id} />
			</Suspense>
		);
	}
	return <ConnectAccount title="Akcie a pozice" />;
}
