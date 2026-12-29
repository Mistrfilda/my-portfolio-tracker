import type {
	AssetReport,
	CryptoPortfolio,
	ClosedCryptoPortfolio,
	PortuPortfolio,
	GoalOverview,
	GoalProgress,
} from '../../shared/assets';
import type { ExchangeRatesMode } from '../../shared/reports';
import {
	amounts,
	currency,
	date,
	invalid,
	list,
	nullable,
	number,
	object,
	positive,
	string,
	timestamp,
} from '../api/contracts';
import { integer, parseGoal } from '../dashboard/contracts';
import { reportYear } from './contracts';
import { priceHistory } from './research';

function portfolio<T>(
	value: unknown,
	item: (data: Record<string, unknown>) => T,
): AssetReport<T> {
	const data = object(value);
	if (data.currency !== 'CZK') return invalid();
	return {
		generatedAt: timestamp(data.generatedAt),
		currency: 'CZK',
		total: amounts(data.total),
		items: list(data.items, (v) => item(object(v)), 10000),
	};
}

function asset(value: unknown) {
	const data = object(value);
	return {
		id: string(data.id),
		name: string(data.name),
		ticker: string(data.ticker),
		currency: currency(data.currency),
	};
}

function broker(value: unknown) {
	const data = object(value);
	return { amount: number(data.amount), currency: currency(data.currency) };
}

function purchase(value: unknown) {
	const data = object(value);
	return {
		id: string(data.id),
		orderDate: date(data.orderDate),
		pieces: positive(data.pieces),
		purchasePrice: number(data.purchasePrice),
		brokerCost: broker(data.brokerCost),
	};
}

export function parseCrypto(value: unknown): CryptoPortfolio {
	return portfolio(value, (item) => {
		const price = nullable(item.price, positive);
		const pricedAt = nullable(item.pricedAt, timestamp);
		const positions = list(item.positions, purchase, 10000);
		if ((price === null) !== (pricedAt === null) || !positions.length)
			return invalid();
		return {
			asset: asset(item.asset),
			pieces: positive(item.pieces),
			price,
			pricedAt,
			amounts: amounts(item.amounts),
			currentValueCzk: number(item.currentValueCzk),
			positions,
			history: priceHistory(item.history),
		};
	});
}

export function parseCryptoClosed(
	value: unknown,
	rates: ExchangeRatesMode,
): ClosedCryptoPortfolio {
	if (object(value).rates !== rates) return invalid();
	return {
		rates,
		...portfolio(value, (item) => ({
			asset: asset(item.asset),
			purchase: purchase(item.purchase),
			saleDate: date(item.saleDate),
			salePrice: number(item.salePrice),
			brokerProceeds: broker(item.brokerProceeds),
			amountsCzk: amounts(item.amountsCzk),
		})),
	};
}

function history<T>(
	value: unknown,
	fields: (point: Record<string, unknown>) => T,
) {
	let previous = '';
	return list(
		value,
		(v) => {
			const point = object(v);
			const day = date(point.date);
			if (day <= previous) return invalid();
			previous = day;
			return { date: day, ...fields(point) };
		},
		20000,
	);
}

export function balanceHistory(value: unknown) {
	return history(value, (point) => ({
		currentValue: number(point.currentValue),
		investedAmount: number(point.investedAmount),
	}));
}

export function parsePortu(value: unknown): PortuPortfolio {
	return portfolio(value, (item) => ({
		id: string(item.id),
		name: string(item.name),
		currency: currency(item.currency),
		startDate: date(item.startDate),
		startInvestment: number(item.startInvestment),
		monthlyIncrease: number(item.monthlyIncrease),
		amounts: amounts(item.amounts),
		history: balanceHistory(item.history),
	}));
}

function results(value: unknown) {
	const data = object(value);
	const closed = integer(data.closed, 0, 10000);
	const active = integer(data.active, 0, 10000);
	const successRate = nullable(data.successRate, number);
	if (
		(closed === 0) !== (successRate === null) ||
		(successRate !== null && (successRate < 0 || successRate > 100))
	)
		return invalid();
	return {
		closed,
		active,
		successRate,
		successful: integer(data.successful, 0, closed),
		activeAboveTarget: integer(data.activeAboveTarget, 0, active),
	};
}

export function parseGoalOverview(
	value: unknown,
	requestedYear: number | null,
): GoalOverview {
	const data = object(value);
	const generatedAt = timestamp(data.generatedAt);
	const years = list(data.years, reportYear, 1000);
	const year = reportYear(data.year);
	if (
		year !== (requestedYear ?? Number(generatedAt.slice(0, 4))) ||
		!years.includes(year) ||
		new Set(years).size !== years.length
	)
		return invalid();
	const items = list<GoalProgress>(
		data.items,
		(v) => {
			const entry = object(v);
			const goal = parseGoal(entry.goal);
			const status = entry.status;
			const finalValue = nullable(entry.finalValue, number);
			if (
				(status !== 'active' && status !== 'closed' && status !== 'planned') ||
				(status === 'closed') !== (finalValue !== null) ||
				Number(goal.endDate.slice(0, 4)) !== year
			)
				return invalid();
			return {
				goal,
				status,
				finalValue,
				history: history(entry.history, (p) => ({
					value: number(p.value),
					...(p.plannedValue === undefined
						? {}
						: { plannedValue: number(p.plannedValue) }),
				})),
			};
		},
		10000,
	);
	const goals = new Map(items.map((item) => [item.goal.id, item.goal]));
	if (goals.size !== items.length) return invalid();
	const monthly = list(
		data.monthly,
		(v) => {
			const group = object(v);
			const months = list(group.months, (m) => list(m, string, 10000), 12);
			if (
				months.length !== 12 ||
				months.some((ids, index) =>
					ids.some((id) => {
						const goal = goals.get(id);
						return (
							goal?.repeatable !== 'monthly' ||
							Number(goal.endDate.slice(5, 7)) !== index + 1
						);
					}),
				)
			)
				return invalid();
			return {
				name: string(group.name),
				longestStreak: integer(group.longestStreak, 0, 12),
				results: results(group.results),
				months,
			};
		},
		32,
	);
	return {
		generatedAt,
		year,
		years,
		results: results(data.results),
		annualResults: results(data.annualResults),
		monthly,
		items,
	};
}
