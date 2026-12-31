import { contextBridge, ipcRenderer } from 'electron';
import { SESSION_CHANNELS, type SessionState } from '../shared/session';
import { DASHBOARD_CHANNEL, type DashboardSnapshot } from '../shared/dashboard';
import { STOCKS_CHANNEL, type StockPortfolioResult } from '../shared/stocks';
import { REPORT_CHANNELS, type ReportsBridge } from '../shared/reports';
import {
	NOTIFICATION_CHANNELS,
	type NotificationsBridge,
	type NotificationSettings,
	type NotificationTarget,
} from '../shared/notifications';
import {
	WRITE_CHANNELS,
	type PlanningResult,
	type WriteResult,
} from '../shared/portfolio';
import {
	APP_INFO_CHANNEL,
	type AppInfo,
	type DesktopBridge,
} from '../shared/desktop';

const desktop: DesktopBridge = {
	getAppInfo: (): Promise<AppInfo> =>
		ipcRenderer.invoke(APP_INFO_CHANNEL) as Promise<AppInfo>,
	dashboard: {
		get: () =>
			ipcRenderer.invoke(DASHBOARD_CHANNEL) as Promise<DashboardSnapshot>,
	},
	stocks: {
		get: () =>
			ipcRenderer.invoke(STOCKS_CHANNEL) as Promise<StockPortfolioResult>,
	},
	reports: {
		announcements: (query) =>
			ipcRenderer.invoke(REPORT_CHANNELS.announcements, query) as ReturnType<
				ReportsBridge['announcements']
			>,
		forecasts: () =>
			ipcRenderer.invoke(REPORT_CHANNELS.forecasts) as ReturnType<
				ReportsBridge['forecasts']
			>,
		forecast: (id) =>
			ipcRenderer.invoke(REPORT_CHANNELS.forecast, id) as ReturnType<
				ReportsBridge['forecast']
			>,
		fundamentals: () =>
			ipcRenderer.invoke(REPORT_CHANNELS.fundamentals) as ReturnType<
				ReportsBridge['fundamentals']
			>,
		orderOptions: () =>
			ipcRenderer.invoke(REPORT_CHANNELS.orderOptions) as ReturnType<
				ReportsBridge['orderOptions']
			>,
		expenses: (year, month) =>
			ipcRenderer.invoke(REPORT_CHANNELS.expenses, year, month) as ReturnType<
				ReportsBridge['expenses']
			>,
		workIncome: (year) =>
			ipcRenderer.invoke(REPORT_CHANNELS.workIncome, year) as ReturnType<
				ReportsBridge['workIncome']
			>,
		workReports: (page) =>
			ipcRenderer.invoke(REPORT_CHANNELS.workReports, page) as ReturnType<
				ReportsBridge['workReports']
			>,
		workReport: (id) =>
			ipcRenderer.invoke(REPORT_CHANNELS.workReport, id) as ReturnType<
				ReportsBridge['workReport']
			>,
		independence: (goalId) =>
			ipcRenderer.invoke(REPORT_CHANNELS.independence, goalId) as ReturnType<
				ReportsBridge['independence']
			>,
		projection: (input) =>
			ipcRenderer.invoke(REPORT_CHANNELS.projection, input) as ReturnType<
				ReportsBridge['projection']
			>,
		taxes: (year) =>
			ipcRenderer.invoke(REPORT_CHANNELS.taxes, year) as ReturnType<
				ReportsBridge['taxes']
			>,
		statistics: () =>
			ipcRenderer.invoke(REPORT_CHANNELS.statistics) as ReturnType<
				ReportsBridge['statistics']
			>,
		systemOverview: () =>
			ipcRenderer.invoke(REPORT_CHANNELS.systemOverview) as ReturnType<
				ReportsBridge['systemOverview']
			>,
		periodReports: (page) =>
			ipcRenderer.invoke(REPORT_CHANNELS.periodReports, page) as ReturnType<
				ReportsBridge['periodReports']
			>,
		periodReport: (id) =>
			ipcRenderer.invoke(REPORT_CHANNELS.periodReport, id) as ReturnType<
				ReportsBridge['periodReport']
			>,
		aiAnalyses: (page, type, search = '') =>
			ipcRenderer.invoke(
				REPORT_CHANNELS.aiAnalyses,
				page,
				type,
				search,
			) as ReturnType<ReportsBridge['aiAnalyses']>,
		aiAnalysis: (id) =>
			ipcRenderer.invoke(REPORT_CHANNELS.aiAnalysis, id) as ReturnType<
				ReportsBridge['aiAnalysis']
			>,
		investmentPlans: (page) =>
			ipcRenderer.invoke(REPORT_CHANNELS.investmentPlans, page) as ReturnType<
				ReportsBridge['investmentPlans']
			>,
		investmentPlan: (id) =>
			ipcRenderer.invoke(REPORT_CHANNELS.investmentPlan, id) as ReturnType<
				ReportsBridge['investmentPlan']
			>,
		crypto: () =>
			ipcRenderer.invoke(REPORT_CHANNELS.crypto) as ReturnType<
				ReportsBridge['crypto']
			>,
		cryptoClosed: (rates) =>
			ipcRenderer.invoke(REPORT_CHANNELS.cryptoClosed, rates) as ReturnType<
				ReportsBridge['cryptoClosed']
			>,
		portu: () =>
			ipcRenderer.invoke(REPORT_CHANNELS.portu) as ReturnType<
				ReportsBridge['portu']
			>,
		goalOverview: (year) =>
			ipcRenderer.invoke(REPORT_CHANNELS.goalOverview, year) as ReturnType<
				ReportsBridge['goalOverview']
			>,
		watchlist: () =>
			ipcRenderer.invoke(REPORT_CHANNELS.watchlist) as ReturnType<
				ReportsBridge['watchlist']
			>,
		valuations: () =>
			ipcRenderer.invoke(REPORT_CHANNELS.valuations) as ReturnType<
				ReportsBridge['valuations']
			>,
		research: (id) =>
			ipcRenderer.invoke(REPORT_CHANNELS.research, id) as ReturnType<
				ReportsBridge['research']
			>,
		closed: (year, rates) =>
			ipcRenderer.invoke(REPORT_CHANNELS.closed, year, rates) as ReturnType<
				ReportsBridge['closed']
			>,
		dividends: (year, basis) =>
			ipcRenderer.invoke(REPORT_CHANNELS.dividends, year, basis) as ReturnType<
				ReportsBridge['dividends']
			>,
	},
	portfolio: {
		portu: (input) =>
			ipcRenderer.invoke(WRITE_CHANNELS.portu, input) as Promise<WriteResult>,
		purchase: (input) =>
			ipcRenderer.invoke(
				WRITE_CHANNELS.purchase,
				input,
			) as Promise<WriteResult>,
		sale: (input) =>
			ipcRenderer.invoke(WRITE_CHANNELS.sale, input) as Promise<WriteResult>,
		saveGoal: (input) =>
			ipcRenderer.invoke(
				WRITE_CHANNELS.saveGoal,
				input,
			) as Promise<PlanningResult>,
		saveWatchlist: (input) =>
			ipcRenderer.invoke(
				WRITE_CHANNELS.saveWatchlist,
				input,
			) as Promise<PlanningResult>,
		removeWatchlist: (input) =>
			ipcRenderer.invoke(
				WRITE_CHANNELS.removeWatchlist,
				input,
			) as Promise<PlanningResult>,
		saveScenario: (input) =>
			ipcRenderer.invoke(
				WRITE_CHANNELS.saveScenario,
				input,
			) as Promise<PlanningResult>,
		setDefaultScenario: (input) =>
			ipcRenderer.invoke(
				WRITE_CHANNELS.setDefaultScenario,
				input,
			) as Promise<PlanningResult>,
		recalculateScenario: (input) =>
			ipcRenderer.invoke(
				WRITE_CHANNELS.recalculateScenario,
				input,
			) as Promise<PlanningResult>,
		saveEstimate: (input) =>
			ipcRenderer.invoke(
				WRITE_CHANNELS.saveEstimate,
				input,
			) as Promise<PlanningResult>,
		recalculateAll: () =>
			ipcRenderer.invoke(
				WRITE_CHANNELS.recalculateAll,
			) as Promise<PlanningResult>,
	},
	notifications: {
		history: (cursor) =>
			ipcRenderer.invoke(NOTIFICATION_CHANNELS.history, cursor) as ReturnType<
				NotificationsBridge['history']
			>,
		getSettings: () =>
			ipcRenderer.invoke(
				NOTIFICATION_CHANNELS.getSettings,
			) as Promise<NotificationSettings>,
		setEnabled: (enabled) =>
			ipcRenderer.invoke(
				NOTIFICATION_CHANNELS.setEnabled,
				enabled,
			) as Promise<NotificationSettings>,
		setOpenAtLogin: (enabled) =>
			ipcRenderer.invoke(
				NOTIFICATION_CHANNELS.setOpenAtLogin,
				enabled,
			) as Promise<NotificationSettings>,
		takeTarget: () =>
			ipcRenderer.invoke(
				NOTIFICATION_CHANNELS.takeTarget,
			) as Promise<NotificationTarget | null>,
		onNavigate: (listener) => {
			const handle = () => listener();
			ipcRenderer.on(NOTIFICATION_CHANNELS.navigate, handle);
			return () => {
				ipcRenderer.removeListener(NOTIFICATION_CHANNELS.navigate, handle);
			};
		},
	},
	session: {
		getState: () =>
			ipcRenderer.invoke(SESSION_CHANNELS.get) as Promise<SessionState>,
		signIn: () => ipcRenderer.invoke(SESSION_CHANNELS.signIn) as Promise<void>,
		cancelSignIn: () =>
			ipcRenderer.invoke(SESSION_CHANNELS.cancel) as Promise<void>,
		signOut: () =>
			ipcRenderer.invoke(SESSION_CHANNELS.signOut) as Promise<void>,
		retry: () => ipcRenderer.invoke(SESSION_CHANNELS.retry) as Promise<void>,
		onChange: (listener) => {
			const handle = (_event: Electron.IpcRendererEvent, state: SessionState) =>
				listener(state);
			ipcRenderer.on(SESSION_CHANNELS.changed, handle);
			return () => {
				ipcRenderer.removeListener(SESSION_CHANNELS.changed, handle);
			};
		},
	},
};

contextBridge.exposeInMainWorld('desktop', desktop);
