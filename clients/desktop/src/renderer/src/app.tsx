import { MemoryRouter, Route, Routes } from 'react-router';
import { AppLayout } from '@/components/app-layout';
import { ThemeProvider } from '@/components/theme-provider';
import { SessionProvider } from '@/components/session-provider';
import { OverviewPage } from '@/pages/overview';
import { SettingsPage } from '@/pages/settings';
import { StocksPage } from '@/pages/stocks';
import { ReportPage } from '@/pages/report';

export function App() {
	return (
		<ThemeProvider>
			<SessionProvider>
				<MemoryRouter>
					<Routes>
						<Route element={<AppLayout />}>
							<Route index element={<OverviewPage />} />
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
								path="finance/taxes"
								element={<ReportPage kind="taxes" />}
							/>
							<Route
								path="statistics"
								element={<ReportPage kind="statistics" />}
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
