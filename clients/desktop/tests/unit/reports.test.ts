import { describe, expect, it, vi } from 'vitest';
import { defaultConnection } from '../../src/main/auth/config';
import { ReportsClient } from '../../src/main/reports/client';
import {
	parseCrypto,
	parseCryptoClosed,
	parseGoalOverview,
	parsePortu,
} from '../../src/main/reports/assets';
import {
	closedCryptoFixture,
	cryptoFixture,
	goalsFixture,
	portuFixture,
} from '../fixtures/assets';
import { parseCalendar, parseClosed } from '../../src/main/reports/contracts';
import {
	parseResearch,
	parseValuations,
	parseWatchlist,
} from '../../src/main/reports/research';
import {
	researchFixture,
	watchlistFixture,
	valuationsFixture,
} from '../fixtures/research';
import {
	targetChange,
	compareValuations,
} from '../../src/renderer/src/features/research/format';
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
	it('requests fixed assets and goal endpoints and isolates different years and rate modes', async () => {
		const { request, reports } = setup();
		expect(() => reports.goalOverview(2026.1)).toThrow();
		expect(() => reports.goalOverview('2025' as unknown as number)).toThrow();
		expect(() => reports.cryptoClosed('closing&user=2' as 'closing')).toThrow();
		expect(request).not.toHaveBeenCalled();
		const fixtures = [
			cryptoFixture(),
			closedCryptoFixture('closing'),
			closedCryptoFixture('historical'),
			portuFixture(),
			goalsFixture(),
			goalsFixture(2025),
		];
		for (const value of fixtures)
			request.mockResolvedValueOnce(Response.json(value));
		const crypto = reports.crypto();
		expect(reports.crypto()).toBe(crypto);
		const reads = await Promise.all([
			crypto,
			reports.cryptoClosed('closing'),
			reports.cryptoClosed('historical'),
			reports.portu(),
			reports.goalOverview(null),
			reports.goalOverview(2025),
		]);
		expect(reads.map((result) => result.data)).toEqual(fixtures);
		expect(
			request.mock.calls.map(([url]) => {
				const parsed = new URL(String(url));
				return parsed.pathname + parsed.search;
			}),
		).toEqual([
			'/api/v1/portfolio/crypto',
			'/api/v1/portfolio/crypto/closed?rates=closing',
			'/api/v1/portfolio/crypto/closed?rates=historical',
			'/api/v1/portfolio/portu',
			'/api/v1/portfolio/goals/overview',
			'/api/v1/portfolio/goals/overview?year=2025',
		]);
	});

	it('keeps fractional purchases and missing prices but rejects invalid quotes, balances and exchange rate modes', () => {
		const data = cryptoFixture();
		const item = data.items[0]!;
		item.price = null;
		expect(() => parseCrypto(data)).toThrow();
		item.pricedAt = null;
		expect(parseCrypto({ ...data, unexpected: 'private' })).toEqual(data);
		item.positions[0]!.pieces = 0;
		expect(() => parseCrypto(data)).toThrow();
		expect(() =>
			parseCryptoClosed(closedCryptoFixture('closing'), 'historical'),
		).toThrow();
		const portu = portuFixture();
		portu.items[0]!.history.reverse();
		expect(() => parsePortu(portu)).toThrow();
		expect(() => parsePortu({ ...portuFixture(), currency: 'USD' })).toThrow();
	});

	it('checks year, calendar references, status and chronological goal values', () => {
		expect(() => parseGoalOverview(goalsFixture(), 2025)).toThrow();
		const goals = goalsFixture();
		const months = goals.monthly[0]!.months;
		months[1] = months[0]!;
		expect(() => parseGoalOverview(goals, null)).toThrow();
		months[1] = ['unknown'];
		expect(() => parseGoalOverview(goals, null)).toThrow();
		months.pop();
		expect(() => parseGoalOverview(goals, null)).toThrow();
		const previous = goalsFixture(2025);
		previous.items[0]!.status = 'planned';
		expect(() => parseGoalOverview(previous, 2025)).toThrow();
		previous.items[0]!.status = 'closed';
		previous.items[0]!.history.reverse();
		expect(() => parseGoalOverview(previous, 2025)).toThrow();
	});

	it('only requests research for valid stock IDs and coalesces repeated reads for that ID', async () => {
		const { request, reports } = setup();
		const data = researchFixture();
		const id = data.valuation.quote.stock.id;
		for (const value of [
			null,
			12,
			'',
			[],
			id + '?userId=1',
			'../stocks',
			id + '/../watchlist',
		])
			expect(() => reports.research(value as string)).toThrow();
		expect(request).not.toHaveBeenCalled();
		request
			.mockResolvedValueOnce(Response.json(watchlistFixture()))
			.mockResolvedValueOnce(Response.json(valuationsFixture()))
			.mockResolvedValueOnce(Response.json(data))
			.mockResolvedValueOnce(Response.json(data));
		expect((await reports.watchlist()).data).toEqual(watchlistFixture());
		expect((await reports.valuations()).data).toEqual(valuationsFixture());
		const first = reports.research(id);
		expect(reports.research(id)).toBe(first);
		const other = reports.research(
			valuationsFixture().items[1]!.quote.stock.id,
		);
		expect((await first).data).toEqual(data);
		expect((await other).issue).toBe('invalid-response');
		expect(
			request.mock.calls
				.slice(0, 3)
				.map(([url]) => new URL(String(url)).pathname),
		).toEqual([
			'/api/v1/portfolio/watchlist',
			'/api/v1/portfolio/valuations',
			'/api/v1/portfolio/stocks/' + id + '/research',
		]);
	});

	it('rejects invalid quote matches and impossible model counts', () => {
		const data = watchlistFixture();
		data.items[0]!.currency = 'EUR';
		expect(() => parseWatchlist(data)).toThrow();
		const valuations = valuationsFixture();
		valuations.items[0]!.validModels = 7;
		expect(() => parseValuations(valuations)).toThrow();
	});

	it('keeps only known research fields and checks the stock, timeline and saved analyses', () => {
		const data = researchFixture();
		const id = data.valuation.quote.stock.id;
		const first = data.analyses[0]!;
		expect(
			parseResearch(
				{
					...data,
					analyses: [{ ...first, prompt: 'hidden' }, data.analyses[1]],
				},
				id,
			),
		).toEqual(data);
		expect(() =>
			parseResearch({ ...data, history: data.history.slice().reverse() }, id),
		).toThrow();
		expect(() =>
			parseResearch({ ...data, analyses: [{ ...first, action: 'other' }] }, id),
		).toThrow();
		expect(() =>
			parseResearch({ ...data, analyses: Array(6).fill(first) }, id),
		).toThrow();
		expect(() =>
			parseResearch(
				{
					...data,
					dividends: [
						{
							...data.dividends[0],
							stock: valuationsFixture().items[1]!.quote.stock,
						},
					],
				},
				id,
			),
		).toThrow();
	});

	it('compares targets to current prices and keeps unpriced estimates last in either direction', () => {
		expect(targetChange(80, 100)).toBeCloseTo(-20);
		expect(targetChange(80, 50)).toBeCloseTo(60);
		for (const value of [0, null, -1])
			expect(targetChange(80, value)).toBeNull();
		for (const order of ['highest', 'lowest']) {
			const rows = valuationsFixture().items.sort((a, b) =>
				compareValuations(a, b, order),
			);
			expect(rows.at(-1)?.marginPercent).toBeNull();
			expect(rows[0]?.quote.stock.ticker).toBe(
				order === 'highest' ? 'EXM' : 'NWI',
			);
		}
	});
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
