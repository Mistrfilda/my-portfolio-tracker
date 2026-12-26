import type { DashboardIssue, DashboardSnapshot } from '../../shared/dashboard';
import { ApiClient } from '../api/client';
import type { SessionService } from '../auth/session-service';
import {
	parseCompanyDividends,
	parseDividends,
	parseGoals,
	parseHistory,
	parseRates,
	parseSummary,
} from './contracts';

export function dashboardFailure(issue: DashboardIssue): DashboardSnapshot {
	return {
		summary: { data: null, issue },
		history: { data: null, issue },
		dividends: { data: null, issue },
		lastYear: { data: null, issue },
		rates: { data: null, issue },
		goals: { data: null, issue },
	};
}

export class DashboardClient extends ApiClient {
	async load(token: string): Promise<DashboardSnapshot> {
		// Match the web dashboard's 380-day lookback using the server's calendar day.
		const today = new Intl.DateTimeFormat('sv-SE', {
			timeZone: 'Europe/Prague',
		}).format(new Date());
		const start = new Date(today);
		start.setUTCDate(start.getUTCDate() - 380);
		const from = start.toISOString().slice(0, 10);
		// Settle every read before refreshing so no old-token request remains in flight.
		const results = await Promise.allSettled([
			this.get('dashboard/summary', token, parseSummary),
			this.get('portfolio/dividends?limit=8', token, parseDividends),
			this.get('exchange-rates', token, parseRates),
			this.get('portfolio/goals', token, parseGoals),
			this.get('dashboard/history', token, parseHistory, 1024 * 1024),
			this.get(
				'stock-dividends?exDateFrom=' + from + '&sort=exDateAsc&limit=8',
				token,
				parseCompanyDividends,
			),
		]);
		const [summary, dividends, rates, goals, history, lastYear] = results;
		return {
			summary: settled(summary),
			dividends: settled(dividends),
			rates: settled(rates),
			goals: settled(goals),
			history: settled(history),
			lastYear: settled(lastYear),
		};
	}
}

function settled<T>(result: PromiseSettledResult<T>): T {
	if (result.status === 'rejected') throw result.reason;
	return result.value;
}

export class DashboardService {
	private pending?: Promise<DashboardSnapshot>;

	constructor(
		private readonly auth: Pick<
			SessionService,
			'readAuthenticated' | 'getState'
		>,
		private readonly client: DashboardClient,
	) {}

	get(): Promise<DashboardSnapshot> {
		if (this.auth.getState().status !== 'signed-in')
			return Promise.resolve(dashboardFailure('session'));
		if (!this.pending) {
			this.pending = this.auth
				.readAuthenticated((token) => this.client.load(token))
				.catch(() => dashboardFailure('session'))
				.finally(() => {
					this.pending = undefined;
				});
		}
		return this.pending;
	}
}
