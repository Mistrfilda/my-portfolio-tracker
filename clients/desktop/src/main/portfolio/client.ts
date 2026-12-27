import type {
	PortfolioBridge,
	PortuInput,
	PurchaseInput,
	SaleInput,
	StockOrder,
	WriteResult,
	WriteIssue,
} from '../../shared/portfolio';
import {
	currency,
	date,
	invalid,
	number,
	object,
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

function failure(issue: WriteIssue): WriteResult {
	return { positionId: null, issue };
}

export class PortfolioClient {
	constructor(
		private readonly connection: Connection,
		private readonly request: typeof fetch = fetch,
	) {}

	connect(
		auth: Pick<SessionService, 'getState' | 'writeAuthenticated'>,
	): PortfolioBridge {
		let saving = false;
		const save = async (
			path: string,
			body: PortuInput | PurchaseInput | SaleInput,
		): Promise<WriteResult> => {
			if (auth.getState().status !== 'signed-in') return failure('session');
			if (saving) return failure('busy');
			saving = true;
			try {
				return await auth.writeAuthenticated((token) =>
					this.post(token, path, body),
				);
			} catch {
				return failure('session');
			} finally {
				saving = false;
			}
		};
		return {
			portu: (input) => save('portu/values', portuInput(input)),
			purchase: (input) =>
				save('stocks/purchases', {
					...order(input),
					...(input.accountId === undefined
						? {}
						: { accountId: uuid(input.accountId) }),
				}),
			sale: (input) =>
				save('stocks/sales', {
					...order(input),
					positionId: uuid(input.positionId),
				}),
		};
	}

	private async post(
		token: string,
		path: string,
		body: PortuInput | PurchaseInput | SaleInput,
	): Promise<WriteResult> {
		let response: Response;
		try {
			response = await this.request(
				new URL('api/v1/portfolio/' + path, this.connection.serverUrl + '/'),
				{
					method: 'POST',
					headers: {
						Accept: 'application/json',
						'Content-Type': 'application/json',
						Authorization: 'Bearer ' + token,
					},
					body: JSON.stringify(body),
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
			if (response.status === 409 || response.status === 404)
				return failure('conflict');
			return failure('unknown');
		}
		try {
			const positionId = uuid(
				object(await readJson(response, 4096)).positionId,
			);
			if ('positionId' in body && positionId !== body.positionId)
				return failure('unknown');
			return { positionId, issue: null };
		} catch {
			return failure('unknown');
		}
	}
}
