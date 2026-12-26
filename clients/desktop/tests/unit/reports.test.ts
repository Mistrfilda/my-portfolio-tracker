import { describe, expect, it, vi } from 'vitest';
import { defaultConnection } from '../../src/main/auth/config';
import { ReportsClient } from '../../src/main/reports/client';
import { parseCalendar, parseClosed } from '../../src/main/reports/contracts';
import type { SessionState } from '../../src/shared/session';
import {
	salesFixture,
	calendarFixture,
	calendarResponse,
} from '../fixtures/reports';

function setup() {
	const request = vi.fn<typeof fetch>();
	const auth = {
		getState: vi.fn((): SessionState => ({
			revision: 1,
			status: 'signed-in',
			user: { id: 'test', name: 'Test', username: 'test' },
			issue: null,
			connection: { name: 'Test', serverUrl: 'https://example.test' },
		})),
		readAuthenticated: async <T>(read: (token: string) => Promise<T>) =>
			read('test-token'),
	};
	return {
		request,
		auth,
		reports: new ReportsClient(defaultConnection, request).connect(auth),
	};
}

describe('personal portfolio reports', () => {
	it('restricts requests to fixed endpoints, coalescing only identical filters', async () => {
		const { request, reports } = setup();
		request
			.mockResolvedValueOnce(Response.json(salesFixture()))
			.mockResolvedValueOnce(Response.json(salesFixture(2026, 'historical')))
			.mockResolvedValueOnce(Response.json(calendarResponse('paymentDate')));
		const first = reports.closed(null, 'closing');
		expect(reports.closed(null, 'closing')).toBe(first);
		const second = reports.closed(2026, 'historical');
		const third = reports.dividends(2026, 'paymentDate');
		expect((await first).data).toEqual(salesFixture());
		expect((await second).data).toEqual(salesFixture(2026, 'historical'));
		expect((await third).data).toEqual(calendarFixture('paymentDate'));
		expect(
			request.mock.calls.map(
				([url]) => new URL(String(url)).pathname + new URL(String(url)).search,
			),
		).toEqual([
			'/api/v1/portfolio/stocks/closed?rates=closing',
			'/api/v1/portfolio/stocks/closed?rates=historical&year=2026',
			'/api/v1/portfolio/dividends/calendar?basis=paymentDate&year=2026',
		]);
		for (const [, options] of request.mock.calls)
			expect(options).toMatchObject({
				method: 'GET',
				cache: 'no-store',
				credentials: 'omit',
				redirect: 'error',
				headers: { Authorization: 'Bearer test-token' },
			});
	});
	it('rejects invalid IPC years and modes before making requests', () => {
		const { request, reports } = setup();
		for (const value of [
			undefined,
			[],
			true,
			'2026',
			2025.5,
			1899,
			10000,
			NaN,
		]) {
			expect(() => reports.closed(value as number, 'closing')).toThrow();
			expect(() => reports.dividends(value as number, 'exDate')).toThrow();
		}
		expect(() =>
			reports.closed(null, 'closing&year=2021' as 'closing'),
		).toThrow();
		expect(() => reports.dividends(null, 'other' as 'exDate')).toThrow();
		expect(request).not.toHaveBeenCalled();
	});
	it('rejects mismatched periods, invalid rows and missing sale details', () => {
		const closed = salesFixture();
		expect(() => parseClosed(closed, 2025, 'closing')).toThrow();
		expect(() => parseClosed(closed, null, 'historical')).toThrow();
		closed.items[0]!.sales[0]!.pieces = 1.5;
		expect(() => parseClosed(closed, null, 'closing')).toThrow();
		closed.items[0]!.sales = [];
		expect(() => parseClosed(closed, null, 'closing')).toThrow();
		const annual = salesFixture(2026);
		annual.items[0]!.sales[0]!.saleDate = '2025-01-01';
		expect(() => parseClosed(annual, 2026, 'closing')).toThrow();
	});
	it('keeps forecasts separate, preserves missing date warnings and discards unrequested fields', () => {
		const data = calendarResponse('paymentDate');
		expect(
			parseCalendar(
				{ ...data, internal: 'private', missingRate: 1 },
				null,
				'paymentDate',
			),
		).toEqual({ ...calendarFixture('paymentDate'), missingRate: 1 });
		expect(() => parseCalendar(data, 2025, 'paymentDate')).toThrow();
		expect(() => parseCalendar(data, null, 'exDate')).toThrow();
		data.months[0]!.items[0]!.date = '2026-02-01';
		expect(() => parseCalendar(data, null, 'paymentDate')).toThrow();
		data.months.pop();
		expect(() => parseCalendar(data, null, 'paymentDate')).toThrow();
	});
	it('handles unavailable reports without leaking error text or retaining data on logout', async () => {
		const { request, auth, reports } = setup();
		request
			.mockResolvedValueOnce(new Response('diagnostics', { status: 503 }))
			.mockResolvedValueOnce(new Response('', { status: 404 }));
		expect(await reports.closed(null, 'closing')).toEqual({
			data: null,
			issue: 'data-unavailable',
		});
		expect(await reports.dividends(null, 'exDate')).toEqual({
			data: null,
			issue: 'server',
		});
		auth.getState.mockReturnValue({
			...auth.getState(),
			status: 'signed-out',
			user: null,
		});
		expect(await reports.closed(null, 'closing')).toEqual({
			data: null,
			issue: 'session',
		});
		expect(await reports.dividends(null, 'paymentDate')).toEqual({
			data: null,
			issue: 'session',
		});
		expect(request).toHaveBeenCalledTimes(2);
	});
});
