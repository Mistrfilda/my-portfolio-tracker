import { goalTypes, goalRepetitions } from '../../shared/dashboard';
import { validGoalPeriod } from '../../shared/portfolio';
import { scenarioInput } from '../reports/independence';
import type {
	PlanningReceipt,
	PortfolioBridge,
	PortuInput,
	PurchaseInput,
	SaleInput,
	StockOrder,
	WriteResult,
	WriteIssue,
} from '../../shared/portfolio';
import { dividendTrends } from '../../shared/insights';
import {
	currency,
	date,
	invalid,
	nullable,
	number,
	object,
	option,
	string,
	uuid,
} from '../api/contracts';
import { integer } from '../dashboard/contracts';
import { flag } from '../reports/contracts';
import { readJson } from '../auth/client';
import type { Connection } from '../auth/config';
import { AuthError } from '../auth/errors';
import type { SessionService } from '../auth/session-service';

function amount(value: unknown, allowZero = false) {
	const n = number(value);
	return n <= 999_999_999_999_999 && (allowZero ? n >= 0 : n > 0)
		? n
		: invalid();
}

function portuInput(input: unknown): PortuInput {
	const data = object(input);
	const previous = data.previous === undefined ? null : object(data.previous);
	return {
		positionId: uuid(data.positionId),
		currency: currency(data.currency),
		date: date(data.date),
		currentValue: amount(data.currentValue, true),
		investedAmount: amount(data.investedAmount, true),
		updatePosition: flag(data.updatePosition),
		...(previous
			? {
					previous: {
						currentValue: number(previous.currentValue),
						investedAmount: number(previous.investedAmount),
					},
				}
			: {}),
	};
}

function order(input: unknown): StockOrder {
	const data = object(input);
	const broker =
		data.brokerTotal === undefined ? null : object(data.brokerTotal);
	return {
		stockId: uuid(data.stockId),
		currency: currency(data.currency),
		date: date(data.date),
		pieces: integer(data.pieces, 1, 2147483647),
		pricePerPiece: amount(data.pricePerPiece),
		...(broker
			? {
					brokerTotal: {
						amount: amount(broker.amount),
						currency: currency(broker.currency),
					},
				}
			: {}),
	};
}

function entryText(value: unknown) {
	const text = string(value).trim();
	return text && text.length <= 255 ? text : invalid();
}

function failure(issue: WriteIssue) {
	return { positionId: null, issue };
}

type Method = 'POST' | 'PUT' | 'DELETE';

const forecasts = 'dividends/forecasts';
const estimate = (value: unknown) => nullable(value, (n) => amount(n, true));

export class PortfolioClient {
	constructor(
		private readonly connection: Connection,
		private readonly request: typeof fetch = fetch,
	) {}

	connect(
		auth: Pick<SessionService, 'getState' | 'writeAuthenticated'>,
	): PortfolioBridge {
		let saving = false;
		const save = async <T extends object>(
			method: Method,
			path: string,
			body: object | undefined,
			parse: (data: Record<string, unknown>) => T,
		): Promise<WriteResult<T>> => {
			if (auth.getState().status !== 'signed-in') return failure('session');
			if (saving) return failure('busy');
			saving = true;
			try {
				return await auth.writeAuthenticated((token) =>
					this.submit(token, method, path, body, parse),
				);
			} catch {
				return failure('session');
			} finally {
				saving = false;
			}
		};
		const position = (
			path: string,
			body: PortuInput | PurchaseInput | SaleInput,
		) =>
			save('POST', path, body, (data) => {
				const positionId = uuid(data.positionId);
				if ('positionId' in body && positionId !== body.positionId)
					return invalid();
				return { positionId };
			});
		const plan = (
			method: Method,
			path: string,
			expectedId: string | null | undefined,
			calculate: boolean,
			body?: object,
		) =>
			save(method, path, body, (data): PlanningReceipt => {
				const id = nullable(data.id, uuid);
				const queued = nullable(data.queued, flag);
				if (expectedId === undefined ? id === null : id !== expectedId)
					return invalid();
				if (calculate !== (queued !== null)) return invalid();
				return { id, queued };
			});
		return {
			portu: (input) => position('portu/values', portuInput(input)),
			purchase: (input) =>
				position('stocks/purchases', {
					...order(input),
					...(input.accountId === undefined
						? {}
						: { accountId: uuid(input.accountId) }),
				}),
			sale: (input) =>
				position('stocks/sales', {
					...order(input),
					positionId: uuid(input.positionId),
				}),
			saveGoal: (input) => {
				const data = object(input);
				const id = nullable(data.id, uuid);
				const name = nullable(data.name, entryText);
				const period = {
					type: option(data.type, goalTypes),
					startDate: date(data.startDate),
					endDate: date(data.endDate),
					repeatable: nullable(data.repeatable, (v) =>
						option(v, goalRepetitions),
					),
				};
				if (!validGoalPeriod(period) || (name && [...name].length > 100))
					return invalid();
				if (
					data.scenario !== undefined &&
					(id || period.type !== 'portfolio_value')
				)
					return invalid();
				return plan(
					id ? 'PUT' : 'POST',
					id ? 'goals/' + id : 'goals',
					id ?? undefined,
					false,
					{
						...period,
						name,
						targetValue: amount(data.targetValue),
						...(data.scenario === undefined
							? {}
							: { scenario: scenarioInput(data.scenario) }),
					},
				);
			},
			saveWatchlist: (input) => {
				const data = object(input);
				const id = nullable(data.id, uuid);
				const target = nullable(data.target, amount);
				const unit = nullable(data.currency, currency);
				if (target !== null && (target < 0.01 || !unit)) return invalid();
				return plan(
					id ? 'PUT' : 'POST',
					id ? 'watchlist/' + id : 'watchlist',
					id ?? undefined,
					false,
					{
						name: entryText(data.name),
						ticker: entryText(data.ticker),
						target,
						currency: unit,
					},
				);
			},
			removeWatchlist: (id) =>
				plan('DELETE', 'watchlist/' + uuid(id), id, false),
			saveScenario: (input) => {
				const data = object(input);
				const id = nullable(data.id, uuid);
				return plan(
					id ? 'PUT' : 'POST',
					id ? forecasts + '/' + id : forecasts,
					id ?? undefined,
					true,
					{
						year: integer(data.year, 2025, new Date().getFullYear() + 1),
						trendCode: option(data.trendCode, dividendTrends),
					},
				);
			},
			setDefaultScenario: (id) =>
				plan('POST', forecasts + '/' + uuid(id) + '/default', id, false),
			recalculateScenario: (id) =>
				plan('POST', forecasts + '/' + uuid(id) + '/recalculate', id, true),
			recalculateAll: () => plan('POST', 'dividends/recalculate', null, true),
			saveEstimate: (input) => {
				const data = object(input);
				const id = uuid(data.scenarioId);
				return plan(
					'PUT',
					forecasts + '/' + id + '/estimates/' + uuid(data.recordId),
					id,
					true,
					{
						customNet: estimate(data.customNet),
						customGross: estimate(data.customGross),
						special: estimate(data.special),
						specialGross: estimate(data.specialGross),
					},
				);
			},
		};
	}

	private async submit<T extends object>(
		token: string,
		method: Method,
		path: string,
		body: object | undefined,
		parse: (data: Record<string, unknown>) => T,
	): Promise<WriteResult<T>> {
		let response: Response;
		try {
			response = await this.request(
				new URL('api/v1/portfolio/' + path, this.connection.serverUrl + '/'),
				{
					method,
					headers: {
						Accept: 'application/json',
						...(body ? { 'Content-Type': 'application/json' } : {}),
						Authorization: 'Bearer ' + token,
					},
					...(body ? { body: JSON.stringify(body) } : {}),
					redirect: 'error',
					credentials: 'omit',
					cache: 'no-store',
					signal: AbortSignal.timeout(15000),
				},
			);
		} catch {
			return failure('unknown');
		}
		if (!response.ok) {
			await response.body?.cancel().catch(() => undefined);
			if (response.status === 401) throw new AuthError('expired');
			if (response.status === 403) return failure('permissions');
			if (response.status === 400) return failure('invalid');
			if (response.status === 409 && path.startsWith('watchlist'))
				return failure('duplicate');
			if (response.status === 409 || response.status === 404)
				return failure('conflict');
			return failure('unknown');
		}
		try {
			const receipt = parse(object(await readJson(response, 4096)));
			return { ...receipt, issue: null };
		} catch {
			return failure('unknown');
		}
	}
}
