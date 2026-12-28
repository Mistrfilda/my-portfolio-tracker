import type { EventEmitter } from 'node:events';
import { mkdtemp, readFile, rm, stat, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { defaultConnection } from '../../src/main/auth/config';
import { AuthError } from '../../src/main/auth/errors';
import { NotificationsClient } from '../../src/main/notifications/client';
import { NotificationService } from '../../src/main/notifications/service';
import { NotificationStore } from '../../src/main/notifications/store';
import type { SessionState } from '../../src/shared/session';

const native = vi.hoisted(() => ({
	show: vi.fn<(notification: EventEmitter, id: string) => void>(),
	close: vi.fn(),
	login: vi.fn(),
}));
vi.mock('electron', async () => {
	const { EventEmitter } = await import('node:events');
	return {
		app: {
			isPackaged: false,
			setLoginItemSettings: native.login,
		},
		Notification: class extends EventEmitter {
			static isSupported = () => true;
			constructor(private readonly options: { id: string }) {
				super();
			}
			show() {
				native.show(this, this.options.id);
			}
			close() {
				native.close(this.options.id);
				this.emit('close');
			}
		},
	};
});

const item = {
	id: 'eed960ce-591c-4cfd-b93f-ace8bddc1207',
	createdAt: '2026-12-27T18:00:00+01:00',
	title: 'Nová dividenda',
	body: 'Acme 5 USD',
	target: 'dividends' as const,
};
const second = { ...item, id: 'fe8dbeec-9866-4115-9201-6ba820b88685' };
const start = { items: [], nextCursor: 'v1.1798403922.-', hasMore: false };
const page = {
	items: [item],
	nextCursor: 'v1.1798403923.' + item.id,
	hasMore: false,
};
const history = {
	generatedAt: '2026-12-28T10:00:00+01:00',
	items: [item],
	nextCursor: 'h1.1798390800.' + item.id,
};

afterEach(() => {
	vi.useRealTimers();
	vi.resetAllMocks();
});

describe('notification API', () => {
	it('accepts a populated first history page and validates the cursor and older messages', async () => {
		const request = vi.fn<typeof fetch>(async () => Response.json(history));
		const client = new NotificationsClient(defaultConnection, request);
		expect(await client.history('token', null)).toEqual({
			data: history,
			issue: null,
		});
		const last = { ...history, items: [second], nextCursor: null };
		request.mockResolvedValueOnce(Response.json(last));
		expect(await client.history('token', history.nextCursor)).toEqual({
			data: last,
			issue: null,
		});
		const path =
			defaultConnection.serverUrl + '/api/v1/notifications/history?limit=20';
		expect(request.mock.calls.map(([url]) => String(url))).toEqual([
			path,
			path + '&cursor=' + history.nextCursor,
		]);
		for (const bad of [
			history,
			{ ...history, items: [], nextCursor: 'more' },
			{ ...last, nextCursor: 'invalid&cursor' },
			{ ...last, items: [item, item] },
			{ ...last, items: [{ ...item, target: 'https://example.test/' }] },
			{ ...last, generatedAt: 'invalid' },
		]) {
			request.mockResolvedValueOnce(Response.json(bad));
			expect(await client.history('token', history.nextCursor)).toEqual({
				data: null,
				issue: 'invalid-response',
			});
		}
	});

	it('uses the fixed authenticated endpoint and validates each page', async () => {
		const request = vi.fn<typeof fetch>(async () => Response.json(start));
		const client = new NotificationsClient(defaultConnection, request);
		expect(await client.load('token')).toEqual(start);
		request.mockResolvedValueOnce(Response.json(page));
		expect(await client.load('token', start.nextCursor)).toEqual(page);
		const [url, options] = request.mock.calls[1]!;
		expect(String(url)).toBe(
			defaultConnection.serverUrl +
				'/api/v1/notifications?limit=50&cursor=' +
				start.nextCursor,
		);
		expect(options).toMatchObject({
			headers: { Authorization: 'Bearer token' },
			credentials: 'omit',
			redirect: 'error',
			cache: 'no-store',
		});
		for (const bad of [
			{ ...page, items: [{ ...item, target: 'https://example.test/' }] },
			{ ...page, items: [{ ...item, body: 'a'.repeat(241) }] },
			{ ...page, items: [item, item] },
			{ ...page, nextCursor: start.nextCursor },
			{ ...start, hasMore: true },
			{ ...start, nextCursor: 'unsafe&cursor' },
		]) {
			request.mockResolvedValueOnce(Response.json(bad));
			await expect(client.load('token', start.nextCursor)).rejects.toThrow();
		}
		request.mockResolvedValueOnce(Response.json(page));
		await expect(client.load('token')).rejects.toThrow();
		request.mockResolvedValueOnce(new Response(null, { status: 401 }));
		await expect(client.load('token')).rejects.toEqual(
			new AuthError('expired'),
		);
	});

	it('persists only per-account cursors in a private connection file', async () => {
		const directory = await mkdtemp(join(tmpdir(), 'portfolio-alerts-'));
		try {
			const file = join(directory, 'notifications/first.json');
			const store = await NotificationStore.load(directory, 'first');
			expect(store.enabled).toBe(false);
			await store.setEnabled(true);
			await store.save('alice', page.nextCursor);
			await store.save('bob', start.nextCursor);
			expect((await stat(file)).mode & 0o777).toBe(0o600);
			expect(JSON.parse(await readFile(file, 'utf8'))).toEqual({
				cursors: { alice: page.nextCursor, bob: start.nextCursor },
			});
			const restored = await NotificationStore.load(directory, 'first');
			expect(restored.cursor('alice')).toBe(page.nextCursor);
			expect((await NotificationStore.load(directory, 'other')).enabled).toBe(
				false,
			);
			await Promise.all([
				restored.save('bob', page.nextCursor),
				restored.setEnabled(false),
			]);
			expect((await NotificationStore.load(directory, 'first')).enabled).toBe(
				false,
			);
			await writeFile(file, 'invalid');
			expect((await NotificationStore.load(directory, 'first')).enabled).toBe(
				false,
			);
		} finally {
			await rm(directory, { recursive: true, force: true });
		}
	});
});

function fixture(enabled = true) {
	vi.useFakeTimers();
	native.show.mockImplementation((banner) => {
		banner.emit('show');
	});
	const load = vi.fn<NotificationsClient['load']>().mockResolvedValue(start);
	const getHistory = vi
		.fn<NotificationsClient['history']>()
		.mockResolvedValue({ data: history, issue: null });
	const cursors = new Map<string, string>();
	const store = {
		enabled,
		cursor: (user: string) => cursors.get(user),
		save: vi.fn(async (user: string, cursor: string) => {
			cursors.set(user, cursor);
		}),
		setEnabled: vi.fn(async (value: boolean) => {
			store.enabled = value;
		}),
	};
	const state: SessionState = {
		status: 'signed-in',
		revision: 1,
		issue: null,
		user: { id: 'alice', name: 'Alice', username: 'alice' },
		connection: { name: 'Test', serverUrl: 'https://example.test' },
	};
	const session = {
		getState: () => state,
		retry: vi.fn(async () => undefined),
		readAuthenticated: <T>(read: (token: string) => Promise<T>) =>
			read('token'),
	};
	const focus = vi.fn();
	const service = new NotificationService(
		session,
		{ load, history: getHistory },
		store,
		focus,
	);
	service.sessionChanged(state);
	return { service, state, load, getHistory, store, cursors, focus, session };
}

describe('native notification delivery', () => {
	it('reads history without opt-in, native banners or changes to delivery cursors', async () => {
		const f = fixture(false);
		expect(await f.service.history(null)).toEqual({
			data: history,
			issue: null,
		});
		expect(f.getHistory).toHaveBeenCalledExactlyOnceWith('token', null);
		for (const bad of [
			false,
			0,
			undefined,
			{},
			'',
			'a'.repeat(513),
			'x&limit=1',
		]) {
			expect(() => f.service.history(bad)).toThrow();
		}
		expect(f.getHistory).toHaveBeenCalledOnce();
		expect(f.store.save).not.toHaveBeenCalled();
		expect(f.load).not.toHaveBeenCalled();
		expect(native.show).not.toHaveBeenCalled();
	});

	it('shows a preview without a signed-in account and does not poll', async () => {
		const f = fixture(false);
		f.state.status = 'signed-out';
		f.state.user = null;
		await f.service.setEnabled(true);
		await vi.advanceTimersByTimeAsync(60_000);
		expect(native.close).not.toHaveBeenCalled();
		expect(f.load).not.toHaveBeenCalled();
		f.service.dispose();
		expect(native.close).toHaveBeenCalledWith('preview');
	});

	it('only starts after successful opt-in and stops immediately when disabled', async () => {
		const f = fixture(false);
		expect(() => f.service.setOpenAtLogin(true)).toThrow();
		expect(native.login).not.toHaveBeenCalled();
		native.show.mockImplementationOnce((banner) => {
			banner.emit('failed');
		});
		expect(await f.service.setEnabled(true)).toMatchObject({
			enabled: false,
			deliveryFailed: true,
		});
		await vi.advanceTimersByTimeAsync(60_000);
		expect(f.load).not.toHaveBeenCalled();
		expect(await f.service.setEnabled(true)).toMatchObject({
			enabled: true,
			deliveryFailed: false,
		});
		await vi.advanceTimersByTimeAsync(0);
		expect(f.load).toHaveBeenCalledTimes(1);
		await f.service.setEnabled(false);
		await vi.advanceTimersByTimeAsync(60_000);
		expect(f.load).toHaveBeenCalledTimes(1);
	});

	it('skips history, drains pages, handles clicks and refreshes on resume', async () => {
		const f = fixture();
		await vi.advanceTimersByTimeAsync(0);
		expect(native.show).not.toHaveBeenCalled();
		expect(f.cursors.get('alice')).toBe(start.nextCursor);
		f.load
			.mockResolvedValueOnce({ ...page, hasMore: true })
			.mockResolvedValueOnce({
				...page,
				items: [second],
				nextCursor: 'second',
			});
		await vi.advanceTimersByTimeAsync(60_001);
		expect(f.load.mock.calls).toEqual([
			['token', undefined],
			['token', start.nextCursor],
			['token', page.nextCursor],
		]);
		expect(native.show.mock.calls.map(([, id]) => id)).toEqual([
			item.id,
			second.id,
		]);
		native.show.mock.calls[0]![0].emit('click');
		expect(f.focus).toHaveBeenCalledOnce();
		expect(f.service.takeTarget()).toBe('dividends');
		expect(f.service.takeTarget()).toBeNull();
		f.service.sessionChanged({ ...f.state, status: 'restoring', user: null });
		f.service.sessionChanged(f.state);
		await vi.advanceTimersByTimeAsync(0);
		expect(f.load).toHaveBeenLastCalledWith('token', 'second');
		f.service.sessionChanged({ ...f.state, status: 'signing-out', user: null });
		native.show.mock.calls[1]![0].emit('click');
		expect(f.focus).toHaveBeenCalledOnce();
	});

	it('backs off after failures, retrying only unfinished banners and stale disk writes', async () => {
		const f = fixture();
		f.cursors.set('alice', start.nextCursor);
		f.load
			.mockRejectedValueOnce(new Error('offline'))
			.mockResolvedValue({ ...page, items: [item, second] });
		native.show
			.mockImplementationOnce((banner) => {
				banner.emit('show');
			})
			.mockImplementationOnce((banner) => {
				banner.emit('failed');
			});
		await vi.advanceTimersByTimeAsync(119_999);
		expect(f.load).toHaveBeenCalledTimes(1);
		await vi.advanceTimersByTimeAsync(1);
		expect(f.store.save).not.toHaveBeenCalled();
		expect(f.service.getSettings().deliveryFailed).toBe(true);
		f.store.save.mockRejectedValueOnce(new Error('disk'));
		await vi.advanceTimersByTimeAsync(240_000 + 480_000);
		expect(native.show.mock.calls.map(([, id]) => id)).toEqual([
			item.id,
			second.id,
			second.id,
		]);
		expect(f.cursors.get('alice')).toBe(page.nextCursor);
		expect(f.service.getSettings().deliveryFailed).toBe(false);
	});

	it('ignores a pending request after logout and starts the next account separately', async () => {
		const f = fixture();
		f.cursors.set('alice', start.nextCursor);
		let resolve!: (value: typeof page) => void;
		f.load.mockReturnValueOnce(
			new Promise((done) => {
				resolve = done;
			}),
		);
		await vi.advanceTimersByTimeAsync(90_000);
		expect(f.load).toHaveBeenCalledOnce();
		f.service.sessionChanged({ ...f.state, user: null, status: 'signed-out' });
		resolve(page);
		f.service.sessionChanged({
			...f.state,
			user: { ...f.state.user!, id: 'bob' },
		});
		await vi.advanceTimersByTimeAsync(0);
		expect(f.load).toHaveBeenLastCalledWith('token', undefined);
		expect(f.store.save).toHaveBeenCalledExactlyOnceWith(
			'bob',
			start.nextCursor,
		);
		expect(native.show).not.toHaveBeenCalled();
		f.service.dispose();
		await vi.advanceTimersByTimeAsync(300_000);
		expect(f.load).toHaveBeenCalledTimes(2);
	});

	it('waits for native confirmation across a wake-up and retries a timed-out banner', async () => {
		const f = fixture();
		f.cursors.set('alice', start.nextCursor);
		f.load.mockResolvedValue(page);
		native.show.mockImplementationOnce(() => undefined);
		await vi.advanceTimersByTimeAsync(0);
		f.service.sessionChanged({ ...f.state, status: 'restoring', user: null });
		f.service.sessionChanged(f.state);
		await vi.advanceTimersByTimeAsync(30_000);
		expect(f.load).toHaveBeenCalledTimes(2);
		expect(native.show).toHaveBeenCalledOnce();
		expect(native.close).toHaveBeenCalledWith(item.id);
		expect(f.cursors.get('alice')).toBe(start.nextCursor);
		await vi.advanceTimersByTimeAsync(120_000);
		expect(native.show).toHaveBeenCalledTimes(2);
		expect(f.cursors.get('alice')).toBe(page.nextCursor);
	});

	it('resumes an unfinished page after transient session loss without retrying an expired login', async () => {
		const f = fixture();
		f.cursors.set('alice', start.nextCursor);
		f.load.mockResolvedValue({ ...page, items: [item, second] });
		native.show
			.mockImplementationOnce((banner) => {
				banner.emit('show');
			})
			.mockImplementationOnce((banner) => {
				banner.emit('failed');
			});
		await vi.advanceTimersByTimeAsync(0);
		native.show.mock.calls[0]![0].emit('close');
		f.service.sessionChanged({ ...f.state, status: 'restoring', user: null });
		f.service.sessionChanged({
			...f.state,
			status: 'unavailable',
			issue: 'network',
			user: null,
		});
		await vi.advanceTimersByTimeAsync(60_000);
		expect(f.session.retry).toHaveBeenCalledOnce();
		f.service.sessionChanged(f.state);
		await vi.advanceTimersByTimeAsync(0);
		expect(native.show.mock.calls.map(([, id]) => id)).toEqual([
			item.id,
			second.id,
			second.id,
		]);
		expect(f.cursors.get('alice')).toBe(page.nextCursor);
		f.service.sessionChanged({
			...f.state,
			status: 'signed-out',
			issue: 'expired',
			user: null,
		});
		await vi.advanceTimersByTimeAsync(300_000);
		expect(f.session.retry).toHaveBeenCalledOnce();
		expect(f.load).toHaveBeenCalledTimes(2);
	});
});
