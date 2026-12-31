import { describe, expect, it, vi } from 'vitest';
import { defaultConnection } from '../../src/main/auth/config';
import { ReportsClient } from '../../src/main/reports/client';
import {
	expenseFixture,
	incomeFixture,
	workFixture,
	workPageFixture,
	taxFixture,
} from '../fixtures/finance';
import {
	parsePeriodReport,
	parsePeriodReports,
	parseStatistics,
} from '../../src/main/reports/statistics';
import {
	statisticsFixture,
	reportsFixture,
	periodFixture,
} from '../fixtures/statistics';
import {
	metricDifference,
	initialPeriods,
	rankedAssets,
} from '../../src/renderer/src/features/statistics/periods';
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
import {
	parseCalendar,
	parseClosed,
	parseSystemOverview,
} from '../../src/main/reports/contracts';
import {
	parseAiAnalyses,
	parseAiAnalysis,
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
	compareCompanies,
	splitAnalysisText,
	targetChange,
	compareValuations,
} from '../../src/renderer/src/features/research/format';
import {
	parseInvestmentPlan,
	parseInvestmentPlans,
} from '../../src/main/reports/plans';
import {
	analysesFixture,
	analysisFixture,
	marketFixture,
} from '../fixtures/analyses';
import { planFixture, cashPlanFixture, plansFixture } from '../fixtures/plans';
import type { SessionState } from '../../src/shared/session';
import {
	salesFixture,
	calendarFixture,
	calendarResponse,
	systemOverviewFixture,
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

describe('personal finance reports', () => {
	it('checks periods, pages and identifiers before making any request', async () => {
		const { request, reports } = setup();
		expect(defaultConnection.scopes).toContain('finance:read');
		expect(() => reports.expenses(2026, 13)).toThrow();
		expect(() => reports.expenses(2026, 1.5)).toThrow();
		expect(() => reports.workIncome(2019)).toThrow();
		expect(() => reports.workReports(0)).toThrow();
		expect(() => reports.workReport('../taxes')).toThrow();
		expect(() => reports.taxes(2101)).toThrow();
		expect(request).not.toHaveBeenCalled();
		const expenses = expenseFixture();
		const month = { ...expenses, month: 6, dividendIncome: null };
		const work = workFixture();
		request
			.mockResolvedValueOnce(
				Response.json({ ...expenses, rawBankDetails: 'excluded' }),
			)
			.mockResolvedValueOnce(Response.json(month))
			.mockResolvedValueOnce(Response.json(incomeFixture()))
			.mockResolvedValueOnce(Response.json(workPageFixture()))
			.mockResolvedValueOnce(
				Response.json({ ...work, gitlabItems: ['excluded'] }),
			)
			.mockResolvedValueOnce(Response.json(taxFixture()));
		const annual = reports.expenses(2026, null);
		expect(reports.expenses(2026, null)).toBe(annual);
		expect((await annual).data).toEqual(expenses);
		expect((await reports.expenses(2026, 6)).data).toEqual(month);
		expect((await reports.workIncome(2026)).data).toEqual(incomeFixture());
		expect((await reports.workReports(1)).data).toEqual(workPageFixture());
		expect((await reports.workReport(work.report.id)).data).toEqual(work);
		expect((await reports.taxes(2026)).data).toEqual(taxFixture());
		expect(
			request.mock.calls.map(([url, options]) => {
				const target = new URL(String(url));
				return options?.method + ' ' + target.pathname + target.search;
			}),
		).toEqual([
			'GET /api/v1/finance/expenses?year=2026',
			'GET /api/v1/finance/expenses?year=2026&month=6',
			'GET /api/v1/finance/work-income?year=2026',
			'GET /api/v1/finance/work-reports?page=1',
			'GET /api/v1/finance/work-reports/' + work.report.id,
			'GET /api/v1/finance/taxes?year=2026',
		]);
	});

	it('rejects mismatched periods, records and malformed financial data', async () => {
		const { request, reports } = setup();
		const tax = taxFixture();
		const empty = {
			...tax,
			latestStatus: null,
			processedAt: null,
			snapshot: null,
		};
		request
			.mockResolvedValueOnce(Response.json(expenseFixture()))
			.mockResolvedValueOnce(
				Response.json({ ...incomeFixture(), currency: 'USD' }),
			)
			.mockResolvedValueOnce(Response.json(workPageFixture()))
			.mockResolvedValueOnce(Response.json(workFixture()))
			.mockResolvedValueOnce(
				Response.json({
					...tax,
					snapshot: { ...tax.snapshot, liability: '0' },
				}),
			)
			.mockResolvedValueOnce(Response.json(tax))
			.mockResolvedValueOnce(Response.json(empty));
		expect((await reports.expenses(2026, 4)).issue).toBe('invalid-response');
		expect((await reports.workIncome(2026)).issue).toBe('invalid-response');
		expect((await reports.workReports(2)).issue).toBe('invalid-response');
		expect(
			(await reports.workReport('00000000-0000-4000-8000-000000000124')).issue,
		).toBe('invalid-response');
		expect((await reports.taxes(2026)).issue).toBe('invalid-response');
		expect((await reports.taxes(2025)).issue).toBe('invalid-response');
		expect((await reports.taxes(2026)).data).toEqual(empty);
	});
});

describe('personal portfolio reports', () => {
	it('puts both kinds of buys together by ticker and sells last across company scopes', () => {
		const { companies } = analysisFixture();
		companies[2]!.ticker = 'ABC10';
		companies[4]!.ticker = 'abc2';
		const other = companies[3]!;
		companies.push(
			{ ...other, ticker: null, analysis: { ...other.analysis, action: null } },
			{
				...other,
				ticker: 'XYZ',
				analysis: { ...other.analysis, action: 'not_interesting' },
			},
		);
		expect(
			companies.sort(compareCompanies).map(({ ticker }) => ticker),
		).toEqual(['abc2', 'ABC10', 'EXM', 'ULS', 'WST', 'XYZ', null, 'ALT']);
	});

	it('highlights amounts and percentages without rewriting the analysis or marking dates and tickers', () => {
		const text =
			'K 20. 12. 2026: 1 200,50 Kč, $32.15, 98 EUR a 3,25\u00a0%.\nEXM2 +12 %, −2 % <b>text</b>';
		const parts = splitAnalysisText(text);
		expect(parts.join('')).toBe(text);
		expect(parts.filter((_, index) => index % 2)).toEqual([
			'1 200,50 Kč',
			'$32.15',
			'98 EUR',
			'3,25\u00a0%',
			'+12 %',
			'−2 %',
		]);
	});

	it('requests only validated AI history pages, scopes and run IDs', async () => {
		const { request, reports } = setup();
		const detail = analysisFixture();
		const { id } = detail.run;
		expect(() => reports.aiAnalyses(0, 'all')).toThrow();
		expect(() => reports.aiAnalyses(1, 'all', 'x'.repeat(101))).toThrow();
		expect(() =>
			reports.aiAnalyses(1, 'market&user=other' as 'market'),
		).toThrow();
		expect(() => reports.aiAnalysis('../other')).toThrow();
		expect(request).not.toHaveBeenCalled();
		const filtered = {
			...analysesFixture(),
			page: 2,
			items: [detail.run],
			hasMore: false,
		};
		request
			.mockResolvedValueOnce(Response.json(analysesFixture()))
			.mockResolvedValueOnce(Response.json(filtered))
			.mockResolvedValueOnce(
				Response.json({
					...detail,
					rawResponse: 'private',
					run: {
						...detail.run,
						generatedPrompt: 'private',
						inputSnapshot: 'private',
					},
					companies: detail.companies.map((item) => ({
						...item,
						structuredData: 'private',
					})),
				}),
			);
		expect((await reports.aiAnalyses(1, 'all')).data).toEqual(
			analysesFixture(),
		);
		expect((await reports.aiAnalyses(2, 'portfolio', 'A&B')).data).toEqual(
			filtered,
		);
		const result = reports.aiAnalysis(id);
		expect(reports.aiAnalysis(id)).toBe(result);
		expect((await result).data).toEqual(detail);
		expect(
			request.mock.calls.map(([url, options]) => {
				const target = new URL(String(url));
				return options?.method + ' ' + target.pathname + target.search;
			}),
		).toEqual([
			'GET /api/v1/portfolio/ai-analyses?page=1',
			'GET /api/v1/portfolio/ai-analyses?page=2&type=portfolio&search=A%26B',
			'GET /api/v1/portfolio/ai-analyses/' + id,
		]);
	});

	it('checks completed run and company identities, allowing market-only summaries', () => {
		const page = analysesFixture();
		const market = marketFixture();
		const detail = analysisFixture();
		const { id } = detail.run;
		const company = detail.companies[0]!;
		expect(parseAiAnalysis(market, market.run.id)).toEqual(market);
		expect(() => parseAiAnalyses(page, 2)).toThrow();
		expect(() => parseAiAnalysis(market, id)).toThrow();
		expect(() =>
			parseAiAnalysis(
				{ ...detail, run: { ...detail.run, processedAt: null } },
				id,
			),
		).toThrow();
		expect(() =>
			parseAiAnalysis({ ...detail, companies: [company, company] }, id),
		).toThrow();
		expect(() =>
			parseAiAnalysis(
				{ ...detail, sections: [{ label: 'Note', text: 42 }] },
				id,
			),
		).toThrow();
		for (const change of [
			{ source: 'other' },
			{ action: 'invalid' },
			{ assessment: 'invalid' },
			{ dividendStatus: 'invalid' },
			{ dividendYieldPercent: '4.5%' },
			{ marginOfSafetyPercent: Infinity },
			{ snapshotPrice: { currency: 'invalid', price: 12 } },
			{ createdAt: market.run.createdAt },
		]) {
			const row = { ...company, analysis: { ...company.analysis, ...change } };
			expect(() =>
				parseAiAnalysis({ ...detail, companies: [row] }, id),
			).toThrow();
		}
	});

	it('keeps analyses from older servers readable without snapshot metrics', () => {
		const detail = analysisFixture();
		const company = detail.companies[0]!;
		const analysis = {
			...company.analysis,
			assessment: undefined,
			dividendStatus: undefined,
			dividendYieldPercent: undefined,
			marginOfSafetyPercent: undefined,
			snapshotPrice: undefined,
		};
		const result = parseAiAnalysis(
			{ ...detail, companies: [{ ...company, analysis }] },
			detail.run.id,
		);
		expect(result.companies[0]!.analysis).toMatchObject({
			action: 'consider_selling',
			assessment: null,
			dividendStatus: null,
			dividendYieldPercent: null,
			marginOfSafetyPercent: null,
			snapshotPrice: null,
		});
	});

	it('requests only the selected page and completed investment plan over GET', async () => {
		const { request, reports } = setup();
		const detail = planFixture();
		const { id } = detail.plan;
		for (const page of [0, 1.2, 1_000_001, NaN, '2'])
			expect(() => reports.investmentPlans(page as number)).toThrow();
		for (const bad of ['../plans', id + '?user=other', id + '/import'])
			expect(() => reports.investmentPlan(bad)).toThrow();
		expect(request).not.toHaveBeenCalled();
		request
			.mockResolvedValueOnce(Response.json(plansFixture()))
			.mockResolvedValueOnce(
				Response.json({
					...detail,
					inputSnapshot: 'private',
					rawResponse: 'private',
					decision: { ...detail.decision, notes: 'private' },
				}),
			)
			.mockResolvedValueOnce(Response.json(cashPlanFixture()));
		expect((await reports.investmentPlans(1)).data).toEqual(plansFixture());
		const result = reports.investmentPlan(id);
		expect(reports.investmentPlan(id)).toBe(result);
		expect((await result).data).toEqual(detail);
		expect((await reports.investmentPlan(id)).issue).toBe('invalid-response');
		expect(
			request.mock.calls.map(([url, options]) => {
				const target = new URL(String(url));
				return options?.method + ' ' + target.pathname + target.search;
			}),
		).toEqual([
			'GET /api/v1/portfolio/investment-plans?page=1',
			'GET /api/v1/portfolio/investment-plans/' + id,
			'GET /api/v1/portfolio/investment-plans/' + id,
		]);
	});

	it('checks plan identity, deployment and budget, including cash-only and pending plans', () => {
		const page = plansFixture();
		expect(() => parseInvestmentPlans(page, 2)).toThrow();
		expect(() =>
			parseInvestmentPlans(
				{ ...page, items: [page.items[0], page.items[0]] },
				1,
			),
		).toThrow();
		expect(() =>
			parseInvestmentPlans(
				{ ...page, items: [{ ...page.items[0], deployment: 'hold_cash' }] },
				1,
			),
		).toThrow();
		const cash = cashPlanFixture();
		expect(parseInvestmentPlan(cash, cash.plan.id)).toEqual(cash);
		const detail = planFixture();
		const { id } = detail.plan;
		expect(() =>
			parseInvestmentPlan({ ...detail, plan: page.items[0] }, id),
		).toThrow();
		expect(() =>
			parseInvestmentPlan(
				{ ...detail, plan: { ...detail.plan, deployment: 'hold_cash' } },
				id,
			),
		).toThrow();
		const reserve = (amount: number) =>
			parseInvestmentPlan(
				{ ...detail, decision: { ...detail.decision, cashReserveCzk: amount } },
				id,
			);
		expect(reserve(15001).decision.cashReserveCzk).toBe(15001);
		expect(() => reserve(15002)).toThrow();
		expect(() =>
			parseInvestmentPlan(
				{
					...detail,
					decision: {
						...detail.decision,
						deployAmountCzk: 34000,
						cashReserveCzk: 16000,
					},
				},
				id,
			),
		).toThrow();
		detail.plan.deployment = 'invest_all';
		detail.decision.cashReserveCzk = 0;
		detail.decision.deployAmountCzk = 50000;
		detail.decision.deployedPercentOfBudget = 100;
		detail.allocations[0]!.allocationAmountCzk = 35000;
		detail.allocations[0]!.allocationPercentOfBudget = 70;
		detail.projectedStockPortfolioValueCzk = 1050000;
		expect(parseInvestmentPlan(detail, id)).toEqual(detail);
	});

	it('rejects unsafe stock references and inconsistent historical valuation data', () => {
		const detail = planFixture();
		const [first, second] = detail.allocations;
		for (const change of [
			{ stockAssetId: null },
			{ stockAssetId: '../stocks' },
			{ source: 'new' },
			{ priceUsed: 0 },
			{ allocationAmountCzk: 10 },
			{ allocationPercentOfBudget: 110 },
			{ stockAssetTicker: 'OTHER' },
			{ estimatedWholeShares: 0.5 },
			{ valuation: { ...first!.valuation, fairValueHigh: null } },
			{ valuation: { ...first!.valuation, fairValueLow: 180 } },
			{ dividendSafety: { ...first!.dividendSafety, status: 'unsafe' } },
			{ dataQuality: { status: 'insufficient', issues: [] } },
		]) {
			expect(() =>
				parseInvestmentPlan(
					{ ...detail, allocations: [{ ...first, ...change }, second] },
					detail.plan.id,
				),
			).toThrow();
		}
	});

	it('loads system values once per concurrent read and preserves missing and zero counts', async () => {
		const { request, reports } = setup();
		const data = systemOverviewFixture();
		request.mockResolvedValueOnce(Response.json(data));
		const pending = reports.systemOverview();
		expect(reports.systemOverview()).toBe(pending);
		expect(await pending).toEqual({ data, issue: null });
		expect(request).toHaveBeenCalledTimes(1);
		const [url, options] = request.mock.calls[0]!;
		expect(options?.method).toBe('GET');
		expect(new URL(String(url)).pathname).toBe('/api/v1/system/overview');
	});

	it('rejects malformed system values', () => {
		for (const invalid of [
			{ priceTotal: null },
			{ analystTargetCount: -1 },
			{ cnbCurrencyCount: 1.5 },
			{ pseUpdatedAt: '2026-07-14' },
			{ nginxDeployVersion: 1.2 },
			{ phpDeployVersion: '' },
		])
			expect(() =>
				parseSystemOverview({ ...systemOverviewFixture(), ...invalid }),
			).toThrow();
	});

	it('uses only fixed statistics GET routes and validates identifiers before reading', async () => {
		const { request, reports } = setup();
		const detail = periodFixture();
		const id = detail.report.id;
		for (const page of [0, 1.1, 1_000_001, NaN, '2'])
			expect(() => reports.periodReports(page as number)).toThrow();
		for (const value of ['../reports', id + '?user=other', id + '/export'])
			expect(() => reports.periodReport(value)).toThrow();
		expect(request).not.toHaveBeenCalled();
		request
			.mockResolvedValueOnce(Response.json(statisticsFixture()))
			.mockResolvedValueOnce(Response.json(reportsFixture(2)))
			.mockResolvedValueOnce(Response.json(detail));
		expect((await reports.statistics()).data).toEqual(statisticsFixture());
		expect((await reports.periodReports(2)).data).toEqual(reportsFixture(2));
		const pending = reports.periodReport(id);
		expect(reports.periodReport(id)).toBe(pending);
		expect((await pending).data).toEqual(detail);
		expect(
			request.mock.calls.map(([url, options]) => {
				const parsed = new URL(String(url));
				return options?.method + ' ' + parsed.pathname + parsed.search;
			}),
		).toEqual([
			'GET /api/v1/portfolio/statistics',
			'GET /api/v1/portfolio/period-reports?page=2',
			'GET /api/v1/portfolio/period-reports/' + id,
		]);
	});

	it('verifies saved report status, ID, effective range, missing amounts and sorted history', () => {
		const data = periodFixture();
		const id = data.report.id;
		expect(
			parsePeriodReport(
				{ ...data, report: { ...data.report, processingError: 'private' } },
				id,
			),
		).toEqual(data);
		expect(() => parsePeriodReports(reportsFixture(), 2)).toThrow();
		expect(() =>
			parsePeriodReport(data, reportsFixture().items[2]!.id),
		).toThrow();
		expect(() =>
			parsePeriodReport(
				{ ...data, report: { ...data.report, status: 'queued' } },
				id,
			),
		).toThrow();
		expect(() =>
			parsePeriodReport({ ...data, from: '2025-01-01' }, id),
		).toThrow();
		expect(() =>
			parsePeriodReport(
				{ ...data, history: data.history.slice().reverse() },
				id,
			),
		).toThrow();
		expect(() => parsePeriodReport({ ...data, partial: 1 }, id)).toThrow();
		const statistics = statisticsFixture();
		expect(() =>
			parseStatistics({ ...statistics, items: [statistics.items[1]] }),
		).toThrow();
		expect(() =>
			parseStatistics({
				...statistics,
				items: [...statistics.items, statistics.items[0]],
			}),
		).toThrow();
		statistics.items[0]!.from = '2025-12-01';
		expect(() => parseStatistics(statistics)).toThrow();
	});

	it('selects dashboard periods, uses percentage points and keeps missing contributions last', () => {
		const { items } = statisticsFixture();
		expect(initialPeriods(items, '?year=2026&month=10')).toEqual({
			primary: '2026-10',
			comparison: '2025-10',
		});
		expect(initialPeriods(items, '?year=2021')).toEqual({
			primary: '2026-year',
			comparison: '2025-year',
		});
		expect(
			initialPeriods(items.slice(0, 3), '?year=2026&month=10').comparison,
		).toBe('2026-9');
		expect(initialPeriods(items.slice(0, 1), '').comparison).toBe('');
		expect(metricDifference(3.2, -1, 'rate')).toBe('+4,2 p. b.');
		expect(metricDifference(null, 1, 'rate')).toBe('—');
		expect(metricDifference(0, null, 'amount')).toBe('—');
		const { assets } = periodFixture();
		expect(
			rankedAssets(assets, 'best').map((item) => item.contribution),
		).toEqual([101575, 20000, -4000, null]);
		expect(
			rankedAssets(assets, 'worst').map((item) => item.contribution),
		).toEqual([-4000, 20000, 101575, null]);
	});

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
