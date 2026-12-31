import { defaults, projection } from '../fixtures/independence';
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

describe('financial independence and goals', () => {
	it('only sends validated scenario parameters in a read-only POST', async () => {
		const { request, reports } = setup();
		const input = defaults.defaults;
		expect(() => reports.independence('../other')).toThrow();
		for (const bad of [
			{ annualInflationPercentage: -100 },
			{ currentPortfolioValueCzk: NaN },
			{ withdrawalRatePercentage: 0 },
			{ birthYear: 1900 },
			{ plannedLifespanAge: 101 },
		]) {
			expect(() => reports.projection({ ...input, ...bad })).toThrow();
		}
		expect(request).not.toHaveBeenCalled();
		request.mockResolvedValueOnce(Response.json({ ...defaults, saved: input }));
		expect((await reports.independence(first)).data?.saved).toEqual(input);
		request.mockResolvedValueOnce(Response.json(projection));
		const draft = { ...input, owner: 'other' };
		expect((await reports.projection(draft)).data).toEqual(projection);
		const [url, config] = request.mock.calls[1]!;
		expect(String(url)).toMatch(/finance\/independence$/);
		expect(config?.method).toBe('POST');
		expect(config?.body).toBe(JSON.stringify(input));
		request.mockResolvedValueOnce(Response.json({ ...projection, points: [] }));
		expect((await reports.projection(input)).issue).toBe('invalid-response');
	});
	it('confines goal changes to a valid period and keeps original scenario immutable', async () => {
		const { request, writes } = setup();
		const goal = {
			id: null,
			type: 'portfolio_value',
			name: ' My goal ',
			targetValue: 3000000,
			repeatable: null,
			startDate: '2026-05-01',
			endDate: '2030-01-01',
		} as const;
		for (const bad of [
			{ startDate: '2026-02-31' },
			{ targetValue: 0 },
			{ endDate: '2025-01-01' },
			{ type: 'annual_performance' },
			{ type: 'monthly_income', repeatable: 'quarterly' },
			{ id: first, scenario: defaults.defaults },
			{ id: '../other' },
		] as const) {
			expect(() => writes.saveGoal({ ...goal, ...bad })).toThrow();
		}
		expect(request).not.toHaveBeenCalled();
		const receipt = { id: first, queued: null };
		request.mockResolvedValueOnce(Response.json(receipt));
		expect(
			(await writes.saveGoal({ ...goal, scenario: defaults.defaults })).issue,
		).toBeNull();
		request.mockResolvedValueOnce(Response.json(receipt));
		expect((await writes.saveGoal({ ...goal, id: first })).issue).toBeNull();
		expect(
			request.mock.calls.map(([url, config]) => [
				config?.method,
				new URL(String(url)).pathname,
			]),
		).toEqual([
			['POST', '/api/v1/portfolio/goals'],
			['PUT', '/api/v1/portfolio/goals/' + first],
		]);
		expect(request.mock.calls[1]![1]?.body).not.toContain('scenario');
	});
});

describe('portfolio entries', () => {
	it('validates watchlist inputs, replaces or clears a target and confirms removal', async () => {
		const { request, writes } = setup();
		const entry = {
			id: null,
			name: ' Example ',
			ticker: 'EXM',
			target: 12.25,
			currency: 'USD',
		} as const;
		for (const bad of [
			{ id: '../' },
			{ name: ' ' },
			{ ticker: '' },
			{ target: 0.001 },
			{ currency: null },
		]) {
			expect(() => writes.saveWatchlist({ ...entry, ...bad })).toThrow();
		}
		expect(() => writes.removeWatchlist('other')).toThrow();
		expect(request).not.toHaveBeenCalled();
		const receipt = { id: first, queued: null };
		request.mockResolvedValueOnce(Response.json(receipt));
		const input = { ...entry, owner: 'other' };
		expect(await writes.saveWatchlist(input)).toEqual({
			...receipt,
			issue: null,
		});
		request.mockResolvedValueOnce(new Response(null, { status: 409 }));
		expect((await writes.saveWatchlist(entry)).issue).toBe('duplicate');
		request.mockResolvedValueOnce(Response.json(receipt));
		expect(
			(
				await writes.saveWatchlist({
					...entry,
					id: first,
					target: null,
					currency: null,
				})
			).issue,
		).toBeNull();
		request.mockResolvedValueOnce(Response.json(receipt));
		expect((await writes.removeWatchlist(first)).issue).toBeNull();
		const path = '/api/v1/portfolio/watchlist';
		expect(
			request.mock.calls.map(([url, config]) => [
				config?.method,
				new URL(String(url)).pathname,
			]),
		).toEqual([
			['POST', path],
			['POST', path],
			['PUT', path + '/' + first],
			['DELETE', path + '/' + first],
		]);
		expect(JSON.parse(String(request.mock.calls[0]![1]?.body))).toEqual({
			name: 'Example',
			ticker: 'EXM',
			target: 12.25,
			currency: 'USD',
		});
		expect(request.mock.calls[3]![1]?.body).toBeUndefined();
	});

	it('limits scenario and estimate writes to fixed paths and checks the dispatch receipt', async () => {
		const { request, writes } = setup();
		const input = { id: null, year: 2025, trendCode: 'neutral' } as const;
		const values = {
			customNet: null,
			customGross: 2.5,
			special: 0,
			specialGross: null,
		};
		const row = { scenarioId: first, recordId: second, ...values };
		expect(() => writes.saveScenario({ ...input, year: 2024 })).toThrow();
		expect(() =>
			writes.saveScenario({ ...input, year: new Date().getFullYear() + 2 }),
		).toThrow();
		expect(() => writes.saveEstimate({ ...row, special: -0.1 })).toThrow();
		expect(() => writes.saveEstimate({ ...row, customNet: NaN })).toThrow();
		expect(() =>
			writes.saveEstimate({ ...row, recordId: '../wrong' }),
		).toThrow();
		expect(() => writes.recalculateScenario('not-an-id')).toThrow();
		expect(request).not.toHaveBeenCalled();
		const receipt = { id: first, queued: true };
		request.mockResolvedValueOnce(Response.json(receipt));
		expect(await writes.saveScenario(input)).toEqual({
			...receipt,
			issue: null,
		});
		request.mockResolvedValueOnce(Response.json({ ...receipt, queued: false }));
		expect(await writes.saveEstimate(row)).toEqual({
			id: first,
			queued: false,
			issue: null,
		});
		request.mockResolvedValueOnce(Response.json({ ...receipt, id: null }));
		expect((await writes.recalculateAll()).issue).toBeNull();
		request.mockResolvedValueOnce(Response.json(receipt));
		expect((await writes.recalculateScenario(second)).issue).toBe('unknown');
		request.mockResolvedValueOnce(Response.json({ id: first, queued: null }));
		expect((await writes.setDefaultScenario(first)).issue).toBeNull();
		request.mockResolvedValueOnce(Response.json({ id: first }));
		expect((await writes.saveScenario({ ...input, id: first })).issue).toBe(
			'unknown',
		);
		const path = '/api/v1/portfolio/dividends/forecasts';
		expect(
			request.mock.calls.map(([url, config]) => [
				config?.method,
				new URL(String(url)).pathname,
			]),
		).toEqual([
			['POST', path],
			['PUT', path + '/' + first + '/estimates/' + second],
			['POST', '/api/v1/portfolio/dividends/recalculate'],
			['POST', path + '/' + second + '/recalculate'],
			['POST', path + '/' + first + '/default'],
			['PUT', path + '/' + first],
		]);
		expect(JSON.parse(String(request.mock.calls[1]![1]?.body))).toEqual(values);
	});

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
