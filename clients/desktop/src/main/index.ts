import { join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import {
	app,
	BrowserWindow,
	ipcMain,
	Menu,
	net,
	protocol,
	safeStorage,
	session,
	shell,
	powerMonitor,
	type IpcMainInvokeEvent,
} from 'electron';
import { APP_INFO_CHANNEL, type AppInfo } from '../shared/desktop';
import { SESSION_CHANNELS } from '../shared/session';
import { NOTIFICATION_CHANNELS } from '../shared/notifications';
import { DASHBOARD_CHANNEL } from '../shared/dashboard';
import { STOCKS_CHANNEL } from '../shared/stocks';
import { REPORT_CHANNELS, type ReportsBridge } from '../shared/reports';
import { ReportsClient } from './reports/client';
import { WRITE_CHANNELS } from '../shared/portfolio';
import { PortfolioClient } from './portfolio/client';
import { StocksClient, StocksService } from './stocks/client';
import { DashboardClient, DashboardService } from './dashboard/client';
import { authorize } from './auth/authorize';
import { OAuthClient } from './auth/client';
import { defaultConnection } from './auth/config';
import { SessionService } from './auth/session-service';
import { EncryptedTokenStore } from './auth/token-store';
import { NotificationsClient } from './notifications/client';
import { NotificationService } from './notifications/service';
import { NotificationStore } from './notifications/store';
import {
	APP_URL,
	isTrustedRendererUrl,
	resolveRendererFile,
	validateDevelopmentUrl,
} from './security';

protocol.registerSchemesAsPrivileged([
	{
		scheme: 'app',
		privileges: { standard: true, secure: true, supportFetchAPI: true },
	},
]);

const userDataDirectory = app.commandLine.getSwitchValue('user-data-dir');
if (userDataDirectory) {
	app.setPath('userData', userDataDirectory);
}

const directory = fileURLToPath(new URL('.', import.meta.url));
const developmentUrl =
	!app.isPackaged && process.env.ELECTRON_RENDERER_URL
		? validateDevelopmentUrl(process.env.ELECTRON_RENDERER_URL)
		: undefined;
let mainWindow: BrowserWindow | null = null;
let auth: SessionService | undefined;
const hasInstanceLock = app.requestSingleInstanceLock();
if (!hasInstanceLock) app.quit();

app.on('second-instance', () => {
	if (mainWindow?.isMinimized()) mainWindow.restore();
	mainWindow?.show();
	mainWindow?.focus();
});
app.on('before-quit', () => auth?.dispose());

function assertTrustedSender(
	event: IpcMainInvokeEvent,
	args: unknown[],
	length = 0,
): void {
	if (
		!mainWindow ||
		event.sender !== mainWindow.webContents ||
		event.senderFrame !== mainWindow.webContents.mainFrame ||
		!isTrustedRendererUrl(event.senderFrame.url, developmentUrl) ||
		args.length !== length
	)
		throw new Error('Untrusted desktop message sender or arguments.');
}

function createWindow(): void {
	mainWindow = new BrowserWindow({
		width: 1280,
		height: 820,
		minWidth: 920,
		minHeight: 640,
		title: 'My Portfolio',
		titleBarStyle: 'hiddenInset',
		backgroundColor: '#f7f8fa',
		show: false,
		webPreferences: {
			preload: join(directory, '../preload/index.cjs'),
			nodeIntegration: false,
			contextIsolation: true,
			sandbox: true,
			webSecurity: true,
			webviewTag: false,
		},
	});
	mainWindow.webContents.setWindowOpenHandler(() => ({ action: 'deny' }));
	mainWindow.webContents.on('will-navigate', (event) => event.preventDefault());
	mainWindow.once('ready-to-show', () => mainWindow?.show());
	mainWindow.on('closed', () => {
		mainWindow = null;
	});
	void mainWindow.loadURL(developmentUrl ?? APP_URL);
}

if (hasInstanceLock)
	void app.whenReady().then(async () => {
		const rendererRoot = join(directory, '../renderer');
		protocol.handle('app', (request) => {
			const file = resolveRendererFile(request.url, rendererRoot);
			if (request.method !== 'GET' || file === null) {
				return new Response('Not found', { status: 404 });
			}
			return net.fetch(pathToFileURL(file).toString());
		});

		session.defaultSession.setPermissionRequestHandler(
			(_contents, _permission, callback) => callback(false),
		);
		session.defaultSession.setPermissionCheckHandler(() => false);

		ipcMain.handle(APP_INFO_CHANNEL, (event, ...args: unknown[]): AppInfo => {
			assertTrustedSender(event, args);
			return { name: app.getName(), version: app.getVersion() };
		});

		const notificationStore = await NotificationStore.load(
			app.getPath('userData'),
			defaultConnection.storageKey,
		);
		auth = new SessionService(
			defaultConnection,
			new OAuthClient(defaultConnection),
			new EncryptedTokenStore(
				app.getPath('userData'),
				defaultConnection.storageKey,
				safeStorage,
			),
			(signal) =>
				authorize(defaultConnection, (url) => shell.openExternal(url), signal),
			(state) => {
				notifications.sessionChanged(state);
				if (mainWindow && !mainWindow.isDestroyed()) {
					mainWindow.webContents.send(SESSION_CHANNELS.changed, state);
				}
			},
		);
		const notifications = new NotificationService(
			auth,
			new NotificationsClient(defaultConnection),
			notificationStore,
			() => {
				if (!mainWindow) {
					// The new renderer consumes the pending target after restoring its account.
					createWindow();
					return;
				}
				if (mainWindow.isMinimized()) mainWindow.restore();
				mainWindow.show();
				mainWindow.focus();
				mainWindow.webContents.send(NOTIFICATION_CHANNELS.navigate);
			},
		);
		app.on('before-quit', () => notifications.dispose());
		ipcMain.handle(
			NOTIFICATION_CHANNELS.history,
			(event, ...args: unknown[]) => {
				assertTrustedSender(event, args, 1);
				return notifications.history(args[0]);
			},
		);
		for (const action of ['setEnabled', 'setOpenAtLogin'] as const) {
			ipcMain.handle(
				NOTIFICATION_CHANNELS[action],
				(event, ...args: unknown[]) => {
					assertTrustedSender(event, args, 1);
					if (typeof args[0] !== 'boolean')
						throw new Error('Invalid notification setting.');
					return notifications[action](args[0]);
				},
			);
		}
		const dashboard = new DashboardService(
			auth,
			new DashboardClient(defaultConnection),
		);
		const stocks = new StocksService(auth, new StocksClient(defaultConnection));
		const reports = new ReportsClient(defaultConnection).connect(auth);
		const writes = new PortfolioClient(defaultConnection).connect(auth);
		const registerWrite = <T>(
			channel: string,
			handler: (input: T) => unknown,
		) => {
			ipcMain.handle(channel, (event, ...args: [T]) => {
				assertTrustedSender(event, args, 1);
				return handler(...args);
			});
		};
		registerWrite(WRITE_CHANNELS.portu, writes.portu);
		registerWrite(WRITE_CHANNELS.purchase, writes.purchase);
		registerWrite(WRITE_CHANNELS.sale, writes.sale);
		registerWrite(WRITE_CHANNELS.saveGoal, writes.saveGoal);
		registerWrite(WRITE_CHANNELS.saveWatchlist, writes.saveWatchlist);
		registerWrite(WRITE_CHANNELS.removeWatchlist, writes.removeWatchlist);
		registerWrite(WRITE_CHANNELS.saveScenario, writes.saveScenario);
		registerWrite(WRITE_CHANNELS.setDefaultScenario, writes.setDefaultScenario);
		registerWrite(
			WRITE_CHANNELS.recalculateScenario,
			writes.recalculateScenario,
		);
		registerWrite(WRITE_CHANNELS.saveEstimate, writes.saveEstimate);
		ipcMain.handle(
			REPORT_CHANNELS.announcements,
			(event, ...args: Parameters<ReportsBridge['announcements']>) => {
				assertTrustedSender(event, args, 1);
				return reports.announcements(...args);
			},
		);
		ipcMain.handle(
			REPORT_CHANNELS.forecast,
			(event, ...args: Parameters<ReportsBridge['forecast']>) => {
				assertTrustedSender(event, args, 1);
				return reports.forecast(...args);
			},
		);
		ipcMain.handle(
			REPORT_CHANNELS.expenses,
			(event, ...args: Parameters<ReportsBridge['expenses']>) => {
				assertTrustedSender(event, args, 2);
				return reports.expenses(...args);
			},
		);
		ipcMain.handle(
			REPORT_CHANNELS.workIncome,
			(event, ...args: Parameters<ReportsBridge['workIncome']>) => {
				assertTrustedSender(event, args, 1);
				return reports.workIncome(...args);
			},
		);
		ipcMain.handle(
			REPORT_CHANNELS.workReports,
			(event, ...args: Parameters<ReportsBridge['workReports']>) => {
				assertTrustedSender(event, args, 1);
				return reports.workReports(...args);
			},
		);
		ipcMain.handle(
			REPORT_CHANNELS.workReport,
			(event, ...args: Parameters<ReportsBridge['workReport']>) => {
				assertTrustedSender(event, args, 1);
				return reports.workReport(...args);
			},
		);
		ipcMain.handle(
			REPORT_CHANNELS.independence,
			(event, ...args: Parameters<ReportsBridge['independence']>) => {
				assertTrustedSender(event, args, 1);
				return reports.independence(...args);
			},
		);
		ipcMain.handle(
			REPORT_CHANNELS.projection,
			(event, ...args: Parameters<ReportsBridge['projection']>) => {
				assertTrustedSender(event, args, 1);
				return reports.projection(...args);
			},
		);
		ipcMain.handle(
			REPORT_CHANNELS.taxes,
			(event, ...args: Parameters<ReportsBridge['taxes']>) => {
				assertTrustedSender(event, args, 1);
				return reports.taxes(...args);
			},
		);
		ipcMain.handle(
			REPORT_CHANNELS.closed,
			(event, ...args: Parameters<ReportsBridge['closed']>) => {
				assertTrustedSender(event, args, 2);
				return reports.closed(...args);
			},
		);
		ipcMain.handle(
			REPORT_CHANNELS.dividends,
			(event, ...args: Parameters<ReportsBridge['dividends']>) => {
				assertTrustedSender(event, args, 2);
				return reports.dividends(...args);
			},
		);
		ipcMain.handle(
			REPORT_CHANNELS.research,
			(event, ...args: Parameters<ReportsBridge['research']>) => {
				assertTrustedSender(event, args, 1);
				return reports.research(...args);
			},
		);
		ipcMain.handle(
			REPORT_CHANNELS.cryptoClosed,
			(event, ...args: Parameters<ReportsBridge['cryptoClosed']>) => {
				assertTrustedSender(event, args, 1);
				return reports.cryptoClosed(...args);
			},
		);
		ipcMain.handle(
			REPORT_CHANNELS.goalOverview,
			(event, ...args: Parameters<ReportsBridge['goalOverview']>) => {
				assertTrustedSender(event, args, 1);
				return reports.goalOverview(...args);
			},
		);
		ipcMain.handle(
			REPORT_CHANNELS.periodReports,
			(event, ...args: Parameters<ReportsBridge['periodReports']>) => {
				assertTrustedSender(event, args, 1);
				return reports.periodReports(...args);
			},
		);
		ipcMain.handle(
			REPORT_CHANNELS.periodReport,
			(event, ...args: Parameters<ReportsBridge['periodReport']>) => {
				assertTrustedSender(event, args, 1);
				return reports.periodReport(...args);
			},
		);
		ipcMain.handle(
			REPORT_CHANNELS.aiAnalyses,
			(event, ...args: Parameters<ReportsBridge['aiAnalyses']>) => {
				assertTrustedSender(event, args, 3);
				return reports.aiAnalyses(...args);
			},
		);
		ipcMain.handle(
			REPORT_CHANNELS.aiAnalysis,
			(event, ...args: Parameters<ReportsBridge['aiAnalysis']>) => {
				assertTrustedSender(event, args, 1);
				return reports.aiAnalysis(...args);
			},
		);
		ipcMain.handle(
			REPORT_CHANNELS.investmentPlans,
			(event, ...args: Parameters<ReportsBridge['investmentPlans']>) => {
				assertTrustedSender(event, args, 1);
				return reports.investmentPlans(...args);
			},
		);
		ipcMain.handle(
			REPORT_CHANNELS.investmentPlan,
			(event, ...args: Parameters<ReportsBridge['investmentPlan']>) => {
				assertTrustedSender(event, args, 1);
				return reports.investmentPlan(...args);
			},
		);
		const handlers: Record<string, () => unknown> = {
			[NOTIFICATION_CHANNELS.getSettings]: () => notifications.getSettings(),
			[NOTIFICATION_CHANNELS.takeTarget]: () => notifications.takeTarget(),
			[WRITE_CHANNELS.recalculateAll]: writes.recalculateAll,
			[REPORT_CHANNELS.forecasts]: reports.forecasts,
			[REPORT_CHANNELS.fundamentals]: reports.fundamentals,
			[REPORT_CHANNELS.orderOptions]: reports.orderOptions,
			[REPORT_CHANNELS.statistics]: reports.statistics,
			[REPORT_CHANNELS.systemOverview]: reports.systemOverview,
			[REPORT_CHANNELS.crypto]: reports.crypto,
			[REPORT_CHANNELS.portu]: reports.portu,
			[REPORT_CHANNELS.valuations]: reports.valuations,
			[REPORT_CHANNELS.watchlist]: reports.watchlist,
			[STOCKS_CHANNEL]: () => stocks.get(),
			[DASHBOARD_CHANNEL]: () => dashboard.get(),
			[SESSION_CHANNELS.get]: () => auth!.getState(),
			[SESSION_CHANNELS.signIn]: async () => {
				await auth!.signIn();
				if (auth!.getState().status === 'signed-in') {
					mainWindow?.show();
					mainWindow?.focus();
				}
			},
			[SESSION_CHANNELS.cancel]: () => auth!.cancelSignIn(),
			[SESSION_CHANNELS.signOut]: () => auth!.signOut(),
			[SESSION_CHANNELS.retry]: () => auth!.retry(),
		};
		for (const [channel, handler] of Object.entries(handlers)) {
			ipcMain.handle(channel, (event, ...args: unknown[]) => {
				assertTrustedSender(event, args);
				return handler();
			});
		}
		powerMonitor.on('resume', () => {
			void auth?.retry();
		});
		void auth.initialize();

		Menu.setApplicationMenu(
			Menu.buildFromTemplate([
				{ role: 'appMenu' },
				{ role: 'editMenu' },
				{ role: 'viewMenu' },
				{ role: 'windowMenu' },
			]),
		);

		createWindow();
		app.on('activate', () => {
			if (BrowserWindow.getAllWindows().length === 0) {
				createWindow();
			}
		});
	});

app.on('window-all-closed', () => {
	if (process.platform !== 'darwin') {
		app.quit();
	}
});
