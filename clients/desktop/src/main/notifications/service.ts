import { app, Notification } from 'electron';
import type {
	NotificationItem,
	NotificationSettings,
	NotificationTarget,
	NotificationsBridge,
} from '../../shared/notifications';
import type { SessionState } from '../../shared/session';
import { nullable } from '../api/contracts';
import type { SessionService } from '../auth/session-service';
import { parseCursor, type NotificationsClient } from './client';
import type { NotificationStore } from './store';

const interval = 60_000;

interface Subscription {
	owner: string;
	shown: Set<string>;
	retryDelay: number;
}

export class NotificationService {
	private subscription?: Subscription;
	private paused?: Subscription;
	private timer?: ReturnType<typeof setTimeout>;
	private pendingTarget: NotificationTarget | null = null;
	private deliveryFailed = false;
	private changing = false;
	private disposed = false;
	// Electron removes a native notification when its wrapper is collected.
	private readonly visible = new Map<
		string,
		{ banner: Notification; delivered: Promise<boolean> }
	>();

	constructor(
		private readonly session: Pick<
			SessionService,
			'readAuthenticated' | 'getState' | 'retry'
		>,
		private readonly client: Pick<NotificationsClient, 'load' | 'history'>,
		private readonly store: Pick<
			NotificationStore,
			'enabled' | 'cursor' | 'save' | 'setEnabled'
		>,
		private readonly focus: () => void,
	) {}

	history(cursor: unknown): ReturnType<NotificationsBridge['history']> {
		const position = nullable(cursor, parseCursor);
		return this.session
			.readAuthenticated((token) => this.client.history(token, position))
			.catch(() => ({ data: null, issue: 'session' as const }));
	}

	getSettings(): NotificationSettings {
		const loginItemAvailable = process.platform === 'darwin' && app.isPackaged;
		return {
			enabled: this.store.enabled,
			supported: Notification.isSupported(),
			deliveryFailed: this.deliveryFailed,
			loginItemAvailable,
			openAtLogin: loginItemAvailable && app.getLoginItemSettings().openAtLogin,
		};
	}

	setOpenAtLogin(enabled: boolean) {
		if (!this.getSettings().loginItemAvailable)
			throw new Error('Login items are unavailable.');
		app.setLoginItemSettings({ openAtLogin: enabled });
		const settings = this.getSettings();
		if (settings.openAtLogin !== enabled)
			throw new Error('macOS did not change the login item.');
		return settings;
	}

	async setEnabled(enabled: boolean) {
		if (this.changing) throw new Error('Updating notification settings.');
		if (this.store.enabled === enabled) return this.getSettings();
		this.changing = true;
		try {
			if (enabled) {
				if (
					!Notification.isSupported() ||
					!(await this.show({
						id: 'preview',
						title: 'My Portfolio',
						body: 'Zkušební oznámení z aplikace My Portfolio.',
					}))
				) {
					this.deliveryFailed = true;
					return this.getSettings();
				}
			} else {
				this.stop();
			}
			await this.store.setEnabled(enabled);
			this.deliveryFailed = false;
			return this.getSettings();
		} catch {
			throw new Error('Could not update notification settings.');
		} finally {
			this.changing = false;
			const state = this.session.getState();
			if (state.status !== 'signed-out') this.sessionChanged(state);
		}
	}

	sessionChanged(state: SessionState) {
		if (this.disposed || this.changing) return;
		if (!this.store.enabled || !Notification.isSupported()) {
			this.stop();
			return;
		}
		if (state.status === 'restoring' || state.status === 'unavailable') {
			// A wake-up can precede Wi-Fi. Only retry temporary session failures.
			clearTimeout(this.timer);
			this.paused = this.subscription ?? this.paused;
			this.subscription = undefined;
			if (
				state.status === 'unavailable' &&
				(state.issue === 'network' ||
					state.issue === 'server' ||
					state.issue === 'timeout')
			) {
				this.timer = setTimeout(() => void this.session.retry(), interval);
			}
			return;
		}
		const owner = state.status === 'signed-in' ? state.user?.id : null;
		if (!owner) {
			this.stop();
			return;
		}
		if (this.subscription?.owner === owner) return;
		clearTimeout(this.timer);
		if (this.subscription || (this.paused && this.paused.owner !== owner))
			this.stop();
		this.subscription = {
			owner,
			shown: this.paused?.shown ?? new Set(),
			retryDelay: interval,
		};
		this.paused = undefined;
		this.schedule(this.subscription, 0);
	}

	takeTarget() {
		const target = this.pendingTarget;
		this.pendingTarget = null;
		return this.subscription ? target : null;
	}

	dispose() {
		this.disposed = true;
		this.stop();
	}

	private stop() {
		clearTimeout(this.timer);
		this.subscription = undefined;
		this.paused = undefined;
		this.pendingTarget = null;
		for (const { banner } of this.visible.values()) banner.close();
		this.visible.clear();
	}

	private schedule(subscription: Subscription, delay: number) {
		this.timer = setTimeout(() => void this.poll(subscription), delay);
	}

	private async poll(subscription: Subscription) {
		const { owner, shown } = subscription;
		const cursor = this.store.cursor(owner);
		try {
			const page = await this.session.readAuthenticated((token) =>
				this.client.load(token, cursor),
			);
			if (subscription !== this.subscription) return;
			for (const item of page.items) {
				if (shown.has(item.id)) continue;
				const delivered = await this.show(item, owner);
				if (subscription !== this.subscription) return;
				this.deliveryFailed = !delivered;
				if (!delivered) throw new Error('Notification delivery failed.');
				shown.add(item.id);
			}
			// A failed banner or disk write must not skip the rest of the page.
			if (cursor !== page.nextCursor)
				await this.store.save(owner, page.nextCursor);
			if (subscription !== this.subscription) return;
			shown.clear();
			subscription.retryDelay = interval;
			this.schedule(subscription, page.hasMore ? 0 : interval);
		} catch {
			if (subscription !== this.subscription) return;
			subscription.retryDelay = Math.min(
				subscription.retryDelay * 2,
				15 * interval,
			);
			this.schedule(subscription, subscription.retryDelay);
		}
	}

	private show(
		item: Pick<NotificationItem, 'id' | 'title' | 'body'> & {
			target?: NotificationTarget;
		},
		owner?: string,
	): Promise<boolean> {
		const { id, title, body, target } = item;
		// A resumed poll may reach the same item before macOS confirms delivery.
		const existing = this.visible.get(id);
		if (existing) return existing.delivered;
		const notification = new Notification({ id, title, body, groupId: target });
		// Native close events are not guaranteed. Bound retained objects on long runs.
		if (this.visible.size >= 100) {
			const [oldest, { banner }] = this.visible.entries().next().value!;
			this.visible.delete(oldest);
			banner.close();
		}
		notification.once('click', () => {
			if (
				this.visible.get(id)?.banner !== notification ||
				!target ||
				this.subscription?.owner !== owner
			)
				return;
			this.pendingTarget = target;
			this.focus();
		});
		let resolve!: (success: boolean) => void;
		const delivered = new Promise<boolean>((done) => {
			resolve = done;
		});
		this.visible.set(id, { banner: notification, delivered });
		const timeout = setTimeout(() => {
			finish(false);
			notification.close();
		}, 30_000);
		const finish = (ok: boolean) => {
			clearTimeout(timeout);
			if (!ok && this.visible.get(id)?.banner === notification)
				this.visible.delete(id);
			resolve(ok);
		};
		notification.once('show', () => finish(true));
		notification.once('failed', () => finish(false));
		notification.once('close', () => finish(false));
		try {
			notification.show();
		} catch {
			finish(false);
		}
		return delivered;
	}
}
