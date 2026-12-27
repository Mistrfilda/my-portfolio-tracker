import { describe, it, expect, vi } from 'vitest';
import { defaultConnection } from '../../src/main/auth/config';
import { PortfolioClient } from '../../src/main/portfolio/client';
import { ReportsClient } from '../../src/main/reports/client';
import type { SessionState } from '../../src/shared/session';
import { decimal } from '../../src/renderer/src/features/portfolio/inputs';
import {
	first,
	second,
	announcements,
	scenarios,
	detail,
	options,
	purchase,
	fundamentals,
} from '../fixtures/insights';

function setup() {
	const request = vi.fn<typeof fetch>();
	const authenticated = async <T>(run: (token: string) => Promise<T>) =>
		run('synthetic');
	const auth = {
		getState: vi.fn((): SessionState => ({
			revision: 1,
			status: 'signed-in',
			user: { id: 'fixture', name: 'Test', username: 'test' },
			issue: null,
			connection: { name: 'Test', serverUrl: 'https://example.test' },
		})),
		readAuthenticated: authenticated,
		writeAuthenticated: authenticated,
	};
	return {
		request,
		reports: new ReportsClient(defaultConnection, request).connect(auth),
		writes: new PortfolioClient(defaultConnection, request).connect(auth),
	};
}

describe('portfolio insights', () => {
	it('loads distinct scenarios, announcements, company metrics and order options', async () => {
		const { request, reports } = setup();
		request.mockResolvedValueOnce(Response.json(announcements));
		expect(
			(
				await reports.announcements({
					page: 1,
					search: 'A&B',
					filter: 'held',
					sort: 'stock',
				})
			).data,
		).toEqual(announcements);
		expect(String(request.mock.calls[0]![0])).toContain(
			'announcements?page=1&filter=held&sort=stock&search=A%26B',
		);
		request.mockResolvedValueOnce(Response.json(scenarios));
		expect((await reports.forecasts()).data).toEqual(scenarios);
		request.mockResolvedValueOnce(Response.json(detail));
		expect((await reports.forecast(first)).data).toEqual(detail);
		request.mockResolvedValueOnce(Response.json(fundamentals));
		expect((await reports.fundamentals()).data).toEqual(fundamentals);
		request.mockResolvedValueOnce(Response.json(options));
		expect((await reports.orderOptions()).data).toEqual(options);
	});
	it('rejects invalid IPC filters and mismatched or incomplete responses', async () => {
		const { request, reports } = setup();
		expect(() => reports.forecast('../other')).toThrow();
		expect(() =>
			reports.announcements({
				page: 0,
				search: '',
				filter: 'all',
				sort: 'stock',
			}),
		).toThrow();
		expect(request).not.toHaveBeenCalled();
		request.mockResolvedValueOnce(Response.json(detail));
		expect((await reports.forecast(second)).issue).toBe('invalid-response');
		request.mockResolvedValueOnce(Response.json({ ...detail, months: [] }));
		expect((await reports.forecast(first)).issue).toBe('invalid-response');
		request.mockResolvedValueOnce(
			Response.json({ ...fundamentals, columns: [] }),
		);
		expect((await reports.fundamentals()).issue).toBe('invalid-response');
	});
});

describe('portfolio entries', () => {
	it('validates decimal inputs without silently rounding or changing signs', () => {
		expect(decimal(' 12,25 ')).toBe(12.25);
		expect(decimal('10.5')).toBe(10.5);
		expect(decimal('0', true)).toBe(0);
		for (const value of ['', '1.2,3', '0', '-1', '1e3', '1 2', 'Infinity'])
			expect(decimal(value)).toBeNull();
	});
	it('validates the inputs before any network call', () => {
		const { request, writes } = setup();
		expect(defaultConnection.scopes).toContain('portfolio:write');
		for (const bad of [
			{ stockId: '../stocks' },
			{ date: '2026-02-29' },
			{ pieces: 1.2 },
			{ pieces: 0 },
			{ pricePerPiece: Infinity },
			{ accountId: 'invalid' },
			{ brokerTotal: { currency: 'CZK', amount: -1 } },
		] as const) {
			expect(() => writes.purchase({ ...purchase, ...bad })).toThrow();
		}
		expect(() => writes.sale({ ...purchase, positionId: 'other' })).toThrow();
		expect(() =>
			writes.portu({
				positionId: first,
				date: '2026-12-01',
				currency: 'CZK',
				currentValue: -1,
				investedAmount: 0,
				updatePosition: false,
			}),
		).toThrow();
		expect(request).not.toHaveBeenCalled();
	});
	it('limits submitted fields and prevents concurrent submissions', async () => {
		const { request, writes } = setup();
		request.mockResolvedValueOnce(
			Response.json({ positionId: second, private: 'hidden' }),
		);
		const payload = { ...purchase, owner: 'foreign', path: 'other' };
		const saving = writes.purchase(payload);
		expect(await writes.purchase(payload)).toEqual({
			positionId: null,
			issue: 'busy',
		});
		expect(await saving).toEqual({ positionId: second, issue: null });
		expect(request).toHaveBeenCalledTimes(1);
		const [url, config] = request.mock.calls[0]!;
		expect(String(url)).toBe(
			defaultConnection.serverUrl + '/api/v1/portfolio/stocks/purchases',
		);
		expect(config).toMatchObject({
			method: 'POST',
			credentials: 'omit',
			cache: 'no-store',
			redirect: 'error',
			headers: {
				Authorization: 'Bearer synthetic',
				'Content-Type': 'application/json',
			},
		});
		expect(JSON.parse(String(config?.body))).toEqual(purchase);
	});
	it('sends the previous Portu values and verifies the returned position', async () => {
		const { request, writes } = setup();
		const body = {
			positionId: first,
			date: '2026-12-01',
			currency: 'CZK',
			currentValue: 155,
			investedAmount: 100,
			updatePosition: false,
			previous: { currentValue: 140, investedAmount: 100 },
		} as const;
		request.mockResolvedValueOnce(Response.json({ positionId: first }));
		expect((await writes.portu(body)).positionId).toBe(first);
		expect(JSON.parse(String(request.mock.calls[0]![1]?.body))).toEqual(body);
		request.mockResolvedValueOnce(Response.json({ positionId: second }));
		expect((await writes.sale({ ...purchase, positionId: first })).issue).toBe(
			'unknown',
		);
	});
	it('never retries ambiguous failures or passes server details to the renderer', async () => {
		const { request, writes } = setup();
		for (const [status, issue] of [
			[400, 'invalid'],
			[403, 'permissions'],
			[404, 'conflict'],
			[409, 'conflict'],
			[500, 'unknown'],
		] as const) {
			request.mockResolvedValueOnce(new Response('private', { status }));
			expect(await writes.purchase(purchase)).toEqual({
				positionId: null,
				issue,
			});
		}
		request.mockRejectedValueOnce(new Error('private'));
		expect((await writes.purchase(purchase)).issue).toBe('unknown');
		expect(request).toHaveBeenCalledTimes(6);
	});
});
