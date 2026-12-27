export const NOTIFICATION_CHANNELS = {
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

export interface NotificationSettings {
	enabled: boolean;
	supported: boolean;
	deliveryFailed: boolean;
	openAtLogin: boolean;
	loginItemAvailable: boolean;
}

export interface NotificationsBridge {
	getSettings: () => Promise<NotificationSettings>;
	setEnabled: (enabled: boolean) => Promise<NotificationSettings>;
	setOpenAtLogin: (enabled: boolean) => Promise<NotificationSettings>;
	takeTarget: () => Promise<NotificationTarget | null>;
	onNavigate: (listener: () => void) => () => void;
}
