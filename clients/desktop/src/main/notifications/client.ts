import {
	NOTIFICATION_TARGETS,
	type NotificationItem,
} from '../../shared/notifications';
import { ApiClient } from '../api/client';
import {
	invalid,
	list,
	nullable,
	object,
	option,
	string,
	timestamp,
	uuid,
} from '../api/contracts';

export function parseCursor(value: unknown): string {
	const cursor = string(value);
	return /^[A-Za-z0-9._-]+$/.test(cursor) ? cursor : invalid();
}

function plainText(value: unknown, limit: number) {
	const text = string(value).trim();
	return text && [...text].length <= limit ? text : invalid();
}

function parseItem(value: unknown): NotificationItem {
	const item = object(value);
	return {
		id: uuid(item.id),
		createdAt: timestamp(item.createdAt),
		title: plainText(item.title, 80),
		body: plainText(item.body, 240),
		target: option(item.target, NOTIFICATION_TARGETS),
	};
}

function parseItems(value: unknown) {
	const items = list(value, parseItem, 50);
	if (new Set(items.map((item) => item.id)).size !== items.length)
		return invalid();
	return items;
}

export class NotificationsClient extends ApiClient {
	history(token: string, cursor: string | null) {
		const query = new URLSearchParams({ limit: '20' });
		if (cursor) query.set('cursor', cursor);
		return this.get('notifications/history?' + query, token, (value) => {
			const page = object(value);
			const items = parseItems(page.items);
			const nextCursor = nullable(page.nextCursor, parseCursor);
			if (nextCursor && (!items.length || nextCursor === cursor))
				return invalid();
			return { generatedAt: timestamp(page.generatedAt), items, nextCursor };
		});
	}

	async load(token: string, cursor?: string) {
		const query = new URLSearchParams({ limit: '50' });
		if (cursor) query.set('cursor', cursor);
		const result = await this.get('notifications?' + query, token, (value) => {
			const page = object(value);
			const items = parseItems(page.items);
			const nextCursor = parseCursor(page.nextCursor);
			if (
				typeof page.hasMore !== 'boolean' ||
				(page.hasMore && !items.length) ||
				(items.length && (!cursor || nextCursor === cursor))
			)
				return invalid();
			return { items, nextCursor, hasMore: page.hasMore };
		});
		if (!result.data) throw new Error('Could not load notifications.');
		return result.data;
	}
}
