import { randomUUID } from 'node:crypto';
import { mkdir, readFile, rename, rm, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { object } from '../api/contracts';
import { parseCursor } from './client';

// The presence of a valid file represents opt-in. No notification text is stored.
export class NotificationStore {
	private cursors: Map<string, string> | null = null;
	private writes = Promise.resolve();

	private constructor(private readonly file: string) {}

	static async load(userData: string, storageKey: string) {
		const directory = join(userData, 'notifications');
		const store = new NotificationStore(join(directory, storageKey + '.json'));
		try {
			await mkdir(directory, { recursive: true, mode: 0o700 });
			const data = object(JSON.parse(await readFile(store.file, 'utf8')));
			store.cursors = new Map(
				Object.entries(object(data.cursors)).map(([user, cursor]) => [
					user,
					parseCursor(cursor),
				]),
			);
		} catch {
			// New profiles and unreadable preferences both start with delivery off.
		}
		return store;
	}

	get enabled() {
		return this.cursors !== null;
	}

	cursor(user: string) {
		return this.cursors?.get(user);
	}

	setEnabled(enabled: boolean) {
		return this.update(() => (enabled ? (this.cursors ?? new Map()) : null));
	}

	save(user: string, cursor: string) {
		return this.update(() =>
			this.cursors ? new Map(this.cursors).set(user, cursor) : null,
		);
	}

	// Serialize cursor saves with disabling notifications while a poll is finishing.
	private update(change: () => Map<string, string> | null) {
		const write = this.writes.then(async () => {
			const next = change();
			if (next === null) {
				await rm(this.file, { force: true });
			} else {
				const temporary = this.file + '.' + randomUUID() + '.tmp';
				try {
					await writeFile(
						temporary,
						JSON.stringify({ cursors: Object.fromEntries(next) }),
						{ flag: 'wx', mode: 0o600 },
					);
					await rename(temporary, this.file);
				} finally {
					await rm(temporary, { force: true }).catch(() => undefined);
				}
			}
			this.cursors = next;
		});
		this.writes = write.catch(() => undefined);
		return write;
	}
}
