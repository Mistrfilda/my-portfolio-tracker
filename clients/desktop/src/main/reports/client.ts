import type {
	AnnouncementPage,
	DividendScenarios,
	ForecastDetail,
	Fundamentals,
} from '../../shared/insights';
import type { OrderOptions } from '../../shared/portfolio';
import {
	announcementsPath,
	parseAnnouncements,
	parseScenarios,
	parseForecast,
	parseFundamentals,
	parseOrderOptions,
} from './insights';
import type {
	ExpenseOverview,
	WorkIncomeOverview,
	WorkReportPage,
	WorkReportDetail,
	TaxOverview,
} from '../../shared/finance';
import {
	financeYear,
	financeMonth,
	parseExpenseOverview,
	parseWorkIncomeOverview,
	parseWorkReports,
	parseWorkReportDetail,
	parseTaxOverview,
} from './finance';
import type {
	ClosedCryptoPortfolio,
	CryptoPortfolio,
	PortuPortfolio,
	GoalOverview,
} from '../../shared/assets';
import {
	parseCrypto,
	parseCryptoClosed,
	parsePortu,
	parseGoalOverview,
} from './assets';
import type { DashboardResult } from '../../shared/dashboard';
import type {
	ClosedPortfolio,
	DividendCalendar,
	ReportsBridge,
	SystemOverview,
} from '../../shared/reports';
import { ApiClient } from '../api/client';
import type { SessionService } from '../auth/session-service';
import { nullable, option, uuid, invalid } from '../api/contracts';
import {
	analysisTypes,
	type AnalysisDetail,
	type AnalysisPage,
} from '../../shared/analyses';
import type {
	PortfolioStatistics,
	PeriodReport,
	PeriodReportPage,
} from '../../shared/statistics';
import {
	parseStatistics,
	parsePeriodReports,
	parsePeriodReport,
} from './statistics';
import type { InvestmentPlan, InvestmentPlanPage } from '../../shared/plans';
import { parseInvestmentPlans, parseInvestmentPlan } from './plans';
import {
	parseCalendar,
	parseClosed,
	parseSystemOverview,
	reportPage,
	reportYear,
} from './contracts';
import {
	parseAiAnalyses,
	parseAiAnalysis,
	parseResearch,
	parseWatchlist,
	parseValuations,
	stockId,
} from './research';
import type {
	StockResearch,
	StockWatchlist,
	StockValuations,
} from '../../shared/research';

import type {
	IndependenceDefaults,
	IndependenceProjection,
} from '../../shared/independence';
import { scenarioInput, parseDefaults, parseProjection } from './independence';

type Reads<T> = Map<string, Promise<DashboardResult<T>>>;

export class ReportsClient extends ApiClient {
	connect(
		auth: Pick<SessionService, 'readAuthenticated' | 'getState'>,
	): ReportsBridge {
		const closed: Reads<ClosedPortfolio> = new Map();
		const announcements: Reads<AnnouncementPage> = new Map();
		const forecasts: Reads<DividendScenarios> = new Map();
		const forecast: Reads<ForecastDetail> = new Map();
		const fundamentals: Reads<Fundamentals> = new Map();
		const orderOptions: Reads<OrderOptions> = new Map();
		const expenses: Reads<ExpenseOverview> = new Map();
		const workIncome: Reads<WorkIncomeOverview> = new Map();
		const workReports: Reads<WorkReportPage> = new Map();
		const workReport: Reads<WorkReportDetail> = new Map();
		const independence: Reads<IndependenceDefaults> = new Map();
		const projection: Reads<IndependenceProjection> = new Map();
		const taxes: Reads<TaxOverview> = new Map();
		const dividends: Reads<DividendCalendar> = new Map();
		const watchlist: Reads<StockWatchlist> = new Map();
		const valuations: Reads<StockValuations> = new Map();
		const research: Reads<StockResearch> = new Map();
		const crypto: Reads<CryptoPortfolio> = new Map();
		const cryptoClosed: Reads<ClosedCryptoPortfolio> = new Map();
		const portu: Reads<PortuPortfolio> = new Map();
		const goals: Reads<GoalOverview> = new Map();
		const statistics: Reads<PortfolioStatistics> = new Map();
		const systemOverview: Reads<SystemOverview> = new Map();
		const periodReports: Reads<PeriodReportPage> = new Map();
		const periodReport: Reads<PeriodReport> = new Map();
		const aiAnalyses: Reads<AnalysisPage> = new Map();
		const aiAnalysis: Reads<AnalysisDetail> = new Map();
		const investmentPlans: Reads<InvestmentPlanPage> = new Map();
		const investmentPlan: Reads<InvestmentPlan> = new Map();

		function read<T>(
			pending: Reads<T>,
			path: string,
			fetch: (token: string) => Promise<DashboardResult<T>>,
		): Promise<DashboardResult<T>> {
			const state = auth.getState();
			if (state.status !== 'signed-in')
				return Promise.resolve({ data: null, issue: 'session' });
			const key = state.revision + ':' + path;
			const current = pending.get(key);
			if (current) return current;
			const next = auth
				.readAuthenticated(fetch)
				.catch((): DashboardResult<T> => ({ data: null, issue: 'session' }))
				.finally(() => pending.delete(key));
			pending.set(key, next);
			return next;
		}

		return {
			announcements: (query) => {
				const path = announcementsPath(query);
				return read(announcements, path, (token) =>
					this.get(path, token, (value) =>
						parseAnnouncements(value, query.page),
					),
				);
			},
			forecasts: () => {
				const path = 'portfolio/dividends/forecasts';
				return read(forecasts, path, (token) =>
					this.get(path, token, parseScenarios),
				);
			},
			forecast: (id) => {
				const path = 'portfolio/dividends/forecasts/' + uuid(id);
				return read(forecast, path, (token) =>
					this.get(
						path,
						token,
						(value) => parseForecast(value, id),
						4 * 1024 * 1024,
					),
				);
			},
			fundamentals: () => {
				const path = 'portfolio/valuations/fundamentals';
				return read(fundamentals, path, (token) =>
					this.get(path, token, parseFundamentals, 16 * 1024 * 1024),
				);
			},
			orderOptions: () => {
				const path = 'portfolio/stocks/order-options';
				return read(orderOptions, path, (token) =>
					this.get(path, token, parseOrderOptions, 4 * 1024 * 1024),
				);
			},
			expenses: (year, input) => {
				const month = nullable(input, financeMonth);
				const path =
					'finance/expenses?year=' +
					financeYear(year) +
					(month === null ? '' : '&month=' + month);
				return read(expenses, path, (token) =>
					this.get(
						path,
						token,
						(value) => parseExpenseOverview(value, year, month),
						4 * 1024 * 1024,
					),
				);
			},
			workIncome: (year) => {
				const path = 'finance/work-income?year=' + financeYear(year);
				return read(workIncome, path, (token) =>
					this.get(path, token, (value) =>
						parseWorkIncomeOverview(value, year),
					),
				);
			},
			workReports: (page) => {
				const path = 'finance/work-reports?page=' + reportPage(page);
				return read(workReports, path, (token) =>
					this.get(path, token, (value) => parseWorkReports(value, page)),
				);
			},
			workReport: (id) => {
				const path = 'finance/work-reports/' + uuid(id);
				return read(workReport, path, (token) =>
					this.get(
						path,
						token,
						(value) => parseWorkReportDetail(value, id),
						4 * 1024 * 1024,
					),
				);
			},
			independence: (input) => {
				const id = nullable(input, uuid);
				const path = 'finance/independence' + (id ? '?goalId=' + id : '');
				return read(independence, path, (token) =>
					this.get(path, token, (value) => parseDefaults(value, id !== null)),
				);
			},
			projection: (input) => {
				const body = scenarioInput(input);
				return read(projection, JSON.stringify(body), (token) =>
					this.readReport(
						'finance/independence',
						token,
						(value) => parseProjection(value, body.withdrawalRatePercentage),
						256 * 1024,
						body,
					),
				);
			},
			taxes: (year) => {
				const path = 'finance/taxes?year=' + financeYear(year);
				return read(taxes, path, (token) =>
					this.get(
						path,
						token,
						(value) => parseTaxOverview(value, year),
						4 * 1024 * 1024,
					),
				);
			},
			statistics: () => {
				const path = 'portfolio/statistics';
				return read(statistics, path, (token) =>
					this.get(path, token, parseStatistics, 4 * 1024 * 1024),
				);
			},
			systemOverview: () => {
				const path = 'system/overview';
				return read(systemOverview, path, (token) =>
					this.get(path, token, parseSystemOverview),
				);
			},
			aiAnalyses: (page, type, search = '') => {
				if (typeof search !== 'string' || search.length > 100) return invalid();
				const filter = option(type, analysisTypes);
				const path =
					'portfolio/ai-analyses?page=' +
					reportPage(page) +
					(filter === 'all' ? '' : '&type=' + filter) +
					(search.trim() ? '&search=' + encodeURIComponent(search.trim()) : '');
				return read(aiAnalyses, path, (token) =>
					this.get(path, token, (value) => parseAiAnalyses(value, page)),
				);
			},
			aiAnalysis: (id) => {
				const path = 'portfolio/ai-analyses/' + uuid(id);
				return read(aiAnalysis, path, (token) =>
					this.get(
						path,
						token,
						(value) => parseAiAnalysis(value, id),
						4 * 1024 * 1024,
					),
				);
			},
			investmentPlans: (page) => {
				const path = 'portfolio/investment-plans?page=' + reportPage(page);
				return read(investmentPlans, path, (token) =>
					this.get(path, token, (value) => parseInvestmentPlans(value, page)),
				);
			},
			investmentPlan: (id) => {
				const path = 'portfolio/investment-plans/' + uuid(id);
				return read(investmentPlan, path, (token) =>
					this.get(
						path,
						token,
						(value) => parseInvestmentPlan(value, id),
						4 * 1024 * 1024,
					),
				);
			},
			periodReports: (page) => {
				const path = 'portfolio/period-reports?page=' + reportPage(page);
				return read(periodReports, path, (token) =>
					this.get(path, token, (value) => parsePeriodReports(value, page)),
				);
			},
			periodReport: (id) => {
				const path = 'portfolio/period-reports/' + uuid(id);
				return read(periodReport, path, (token) =>
					this.get(
						path,
						token,
						(value) => parsePeriodReport(value, id),
						4 * 1024 * 1024,
					),
				);
			},
			crypto: () => {
				const path = 'portfolio/crypto';
				return read(crypto, path, (token) =>
					this.get(path, token, parseCrypto, 4 * 1024 * 1024),
				);
			},
			cryptoClosed: (rates) => {
				if (rates !== 'closing' && rates !== 'historical')
					throw new Error('Invalid exchange rate mode.');
				const path = 'portfolio/crypto/closed?rates=' + rates;
				return read(cryptoClosed, path, (token) =>
					this.get(
						path,
						token,
						(value) => parseCryptoClosed(value, rates),
						4 * 1024 * 1024,
					),
				);
			},
			portu: () => {
				const path = 'portfolio/portu';
				return read(portu, path, (token) =>
					this.get(path, token, parsePortu, 4 * 1024 * 1024),
				);
			},
			goalOverview: (input) => {
				const year = nullable(input, reportYear);
				const path =
					'portfolio/goals/overview' + (year === null ? '' : '?year=' + year);
				return read(goals, path, (token) =>
					this.get(
						path,
						token,
						(value) => parseGoalOverview(value, year),
						4 * 1024 * 1024,
					),
				);
			},
			watchlist: () => {
				const path = 'portfolio/watchlist';
				return read(watchlist, path, (token) =>
					this.get(path, token, parseWatchlist, 4 * 1024 * 1024),
				);
			},
			valuations: () => {
				const path = 'portfolio/valuations';
				return read(valuations, path, (token) =>
					this.get(path, token, parseValuations, 4 * 1024 * 1024),
				);
			},
			research: (id) => {
				const path = 'portfolio/stocks/' + stockId(id) + '/research';
				return read(research, path, (token) =>
					this.get(
						path,
						token,
						(value) => parseResearch(value, id),
						4 * 1024 * 1024,
					),
				);
			},
			closed: (year, rates) => {
				if (rates !== 'closing' && rates !== 'historical')
					throw new Error('Invalid exchange rate mode.');
				const path = 'portfolio/stocks/closed?rates=' + rates + period(year);
				return read(closed, path, (token) =>
					this.get(
						path,
						token,
						(value) => parseClosed(value, year, rates),
						4 * 1024 * 1024,
					),
				);
			},
			dividends: (year, basis) => {
				if (basis !== 'exDate' && basis !== 'paymentDate')
					throw new Error('Invalid dividend date basis.');
				const path =
					'portfolio/dividends/calendar?basis=' + basis + period(year);
				return read(dividends, path, (token) =>
					this.get(
						path,
						token,
						(value) => parseCalendar(value, year, basis),
						4 * 1024 * 1024,
					),
				);
			},
		};
	}
}

function period(input: unknown) {
	const year = nullable(input, reportYear);
	return year === null ? '' : '&year=' + year;
}
