import { useEffect, useRef } from 'react';
import { MemoryRouter, Route, Routes, useNavigate } from 'react-router';
import { AppLayout } from '@/components/app-layout';
import { ThemeProvider } from '@/components/theme-provider';
import { SessionProvider } from '@/components/session-provider';
import { OverviewPage } from '@/pages/overview';
import { SettingsPage } from '@/pages/settings';
import { StocksPage } from '@/pages/stocks';
import { ReportPage } from '@/pages/report';
import { notificationRoutes } from '@/lib/notification-routes';
import { useSession } from '@/lib/session';

function NotificationNavigation() {
	const { state } = useSession();
	const userId = state?.status === 'signed-in' ? state.user?.id : null;
	const navigate = useNavigate();
	const openRoute = useRef(navigate);

	useEffect(() => {
		openRoute.current = navigate;
	}, [navigate]);

	useEffect(() => {
		const bridge = window.desktop?.notifications;
		if (!bridge || !userId) return;
		let active = true;
		const openTarget = () => {
			if (!active) return;
			void bridge.takeTarget().then(
				(target) => {
					if (active && target)
						void openRoute.current(notificationRoutes[target].to);
				},
				() => {
					// Keep the current screen if the native window is closing.
				},
			);
		};
		const unsubscribe = bridge.onNavigate(openTarget);
		// Defer consumption so a discarded StrictMode mount cannot lose a click.
		queueMicrotask(openTarget);
		return () => {
			active = false;
			unsubscribe();
		};
	}, [userId]);

	return null;
}

export function App() {
	return (
		<ThemeProvider>
			<SessionProvider>
				<MemoryRouter>
					<NotificationNavigation />
					<Routes>
						<Route element={<AppLayout />}>
							<Route index element={<OverviewPage />} />
							<Route
								path="notifications"
								element={<ReportPage kind="notifications" />}
							/>
							<Route path="settings" element={<SettingsPage />} />
							<Route path="stocks" element={<StocksPage />} />
							<Route
								path="finance/expenses"
								element={<ReportPage kind="expenses" />}
							/>
							<Route
								path="finance/work-income"
								element={<ReportPage kind="workIncome" />}
							/>
							<Route
								path="finance/work-reports"
								element={<ReportPage kind="workReports" />}
							/>
							<Route
								path="finance/independence"
								element={<ReportPage kind="independence" />}
							/>
							<Route
								path="finance/taxes"
								element={<ReportPage kind="taxes" />}
							/>
							<Route
								path="statistics"
								element={<ReportPage kind="statistics" />}
							/>
							<Route
								path="system-value"
								element={<ReportPage kind="systemOverview" />}
							/>
							<Route
								path="ai-analyses"
								element={<ReportPage kind="analyses" />}
							/>
							<Route
								path="investment-plans"
								element={<ReportPage kind="plans" />}
							/>
							<Route path="crypto" element={<ReportPage kind="crypto" />} />
							<Route path="portu" element={<ReportPage kind="portu" />} />
							<Route path="goals" element={<ReportPage kind="goals" />} />
							<Route
								path="watchlist"
								element={<ReportPage kind="watchlist" />}
							/>
							<Route
								path="valuations"
								element={<ReportPage kind="valuations" />}
							/>
							<Route
								path="stocks/closed"
								element={<ReportPage kind="closed" />}
							/>
							<Route
								path="dividends"
								element={<ReportPage kind="dividends" />}
							/>
						</Route>
					</Routes>
				</MemoryRouter>
			</SessionProvider>
		</ThemeProvider>
	);
}
