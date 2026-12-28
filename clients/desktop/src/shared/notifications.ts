import type { DashboardResult } from './dashboard';

export const NOTIFICATION_CHANNELS = {
	history: 'notifications:history',
	getSettings: 'notifications:get-settings',
	setEnabled: 'notifications:set-enabled',
	setOpenAtLogin: 'notifications:set-open-at-login',
	takeTarget: 'notifications:take-target',
	navigate: 'notifications:navigate',
} as const;

export const NOTIFICATION_TARGETS = [
	'overview',
	'goals',
	'dividends',
	'portu',
	'stocks',
] as const;

export type NotificationTarget = (typeof NOTIFICATION_TARGETS)[number];

export interface NotificationItem {
	id: string;
	createdAt: string;
	title: string;
	body: string;
	target: NotificationTarget;
}

export interface NotificationHistory {
	generatedAt: string;
	items: NotificationItem[];
	nextCursor: string | null;
}

export interface NotificationSettings {
	enabled: boolean;
	supported: boolean;
	deliveryFailed: boolean;
	openAtLogin: boolean;
	loginItemAvailable: boolean;
}

export interface NotificationsBridge {
	history: (
		cursor: string | null,
	) => Promise<DashboardResult<NotificationHistory>>;
	getSettings: () => Promise<NotificationSettings>;
	setEnabled: (enabled: boolean) => Promise<NotificationSettings>;
	setOpenAtLogin: (enabled: boolean) => Promise<NotificationSettings>;
	takeTarget: () => Promise<NotificationTarget | null>;
	onNavigate: (listener: () => void) => () => void;
}
