import type { SessionBridge } from './session';
import type { DashboardBridge } from './dashboard';
import type { StocksBridge } from './stocks';
import type { ReportsBridge } from './reports';
import type { PortfolioBridge } from './portfolio';
import type { NotificationsBridge } from './notifications';

export const APP_INFO_CHANNEL = 'app:get-info';

export interface AppInfo {
	name: string;
	version: string;
}

export interface DesktopBridge {
	getAppInfo: () => Promise<AppInfo>;
	session: SessionBridge;
	dashboard: DashboardBridge;
	stocks: StocksBridge;
	reports: ReportsBridge;
	portfolio: PortfolioBridge;
	notifications: NotificationsBridge;
}
