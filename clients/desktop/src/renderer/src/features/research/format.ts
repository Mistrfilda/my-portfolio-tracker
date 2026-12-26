import type { Currency } from '../../../../shared/dashboard';
import type { Estimate, Valuation } from '../../../../shared/research';
import { money } from '../dashboard/format';
import { normalize } from '../stocks/filter';

export const actions = {
	hold: 'Držet',
	consider_selling: 'Zvážit prodej',
	add_more: 'Přikoupit',
	watch_closely: 'Pozorně sledovat',
	consider_buying: 'Zvážit nákup',
	wait: 'Vyčkat',
	not_interesting: 'Bez zájmu',
};
export const confidence = { low: 'Nízká', medium: 'Střední', high: 'Vysoká' };

export const statuses: Record<Valuation['status'], string> = {
	undervalued: 'Podhodnocená',
	fair: 'Férově oceněná',
	overvalued: 'Nadhodnocená',
	unknown: 'Bez hodnocení',
};

export function price(value: number | null, currency: Currency | null) {
	return value === null || currency === null ? '—' : money(value, currency, 2);
}

export function estimate(value: Estimate | null) {
	return value ? price(value.price, value.currency) : '—';
}

export function matches(
	company: { name: string; ticker: string },
	search: string,
) {
	return normalize(company.name + ' ' + company.ticker).includes(
		normalize(search.trim()),
	);
}

export function targetChange(target: number | null, current: number | null) {
	if (
		target === null ||
		target <= 0 ||
		current === null ||
		current <= 0 ||
		!Number.isFinite(current)
	)
		return null;
	const result = (target / current - 1) * 100;
	return Number.isFinite(result) ? result : null;
}

export function compareValuations(a: Valuation, b: Valuation, order: string) {
	const name = a.quote.stock.name.localeCompare(b.quote.stock.name, 'cs-CZ');
	if (order === 'name') return name;
	if (order === 'safety') return b.dividendScore - a.dividendScore || name;
	if (a.marginPercent === null) return b.marginPercent === null ? name : 1;
	if (b.marginPercent === null) return -1;
	return (
		(order === 'lowest'
			? a.marginPercent - b.marginPercent
			: b.marginPercent - a.marginPercent) || name
	);
}
