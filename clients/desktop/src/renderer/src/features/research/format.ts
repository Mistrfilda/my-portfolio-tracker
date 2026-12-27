import type { AnalysisCompany } from '../../../../shared/analyses';
import type { Currency } from '../../../../shared/dashboard';
import type { Estimate, Valuation } from '../../../../shared/research';
import { money } from '../dashboard/format';
import { normalize } from '../stocks/filter';

export const actions = {
	add_more: {
		label: 'Přikoupit',
		rank: 0,
		color: 'bg-positive/10 text-positive',
	},
	consider_buying: {
		label: 'Zvážit nákup',
		rank: 0,
		color: 'bg-positive/10 text-positive',
	},
	hold: { label: 'Držet', rank: 1, color: 'bg-primary/10 text-primary' },
	watch_closely: {
		label: 'Pozorně sledovat',
		rank: 2,
		color: 'bg-warning/10 text-warning',
	},
	wait: { label: 'Vyčkat', rank: 3, color: 'bg-muted text-muted-foreground' },
	not_interesting: {
		label: 'Bez zájmu',
		rank: 4,
		color: 'bg-muted text-muted-foreground',
	},
	unknown: {
		label: 'Bez návrhu',
		rank: 5,
		color: 'bg-muted text-muted-foreground',
	},
	consider_selling: {
		label: 'Zvážit prodej',
		rank: 6,
		color: 'bg-negative/10 text-negative',
	},
};
export const confidence = {
	low: { label: 'Nízká', color: 'text-negative' },
	medium: { label: 'Střední', color: 'text-warning' },
	high: { label: 'Vysoká', color: 'text-positive' },
};

const tickerOrder = new Intl.Collator('cs-CZ', {
	numeric: true,
	sensitivity: 'base',
});

export function compareCompanies(a: AnalysisCompany, b: AnalysisCompany) {
	return (
		actions[a.analysis.action ?? 'unknown'].rank -
			actions[b.analysis.action ?? 'unknown'].rank ||
		tickerOrder.compare(a.ticker || a.name || '', b.ticker || b.name || '') ||
		tickerOrder.compare(a.name ?? '', b.name ?? '')
	);
}

// Keep the original text, including Czech decimal separators and non-breaking spaces.
const amount = /\d+(?:[ \u00a0\u202f,.]\d{3}){0,5}(?:[.,]\d+)?/;
const currencyUnit = /(?:USD|EUR|GBP|CZK|PLN|NOK|Kč)(?!\p{L})|US\$|[$€£]/u;
const figures = new RegExp(
	String.raw`(?<![\p{L}\d])([+−-]?(?:(?:${currencyUnit.source})[ \u00a0]?${amount.source}|${amount.source}[ \u00a0\u202f]?(?:%|${currencyUnit.source})))`,
	'gu',
);

export function splitAnalysisText(text: string) {
	return text.split(figures);
}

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
