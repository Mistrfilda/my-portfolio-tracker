import type {
	StatisticPeriod,
	PeriodMetrics,
	PeriodAsset,
} from '../../../../shared/statistics';
import { date, months, percent, change, money } from '../dashboard/format';

export function periodId(period: StatisticPeriod) {
	return period.year + '-' + (period.month ?? 'year');
}

export function periodName(period: StatisticPeriod) {
	return (
		(period.month === null ? 'Rok' : months[period.month - 1]) +
		' ' +
		period.year
	);
}

export function dates(period: { from: string; to: string }) {
	return date(period.from) + ' – ' + date(period.to);
}

export function initialPeriods(items: StatisticPeriod[], search: string) {
	const query = new URLSearchParams(search);
	const year = Number(query.get('year'));
	const month = query.has('month') ? Number(query.get('month')) : null;
	const selected =
		items.find((item) => item.year === year && item.month === month) ??
		items.find((item) => item.month === null);
	if (!selected) return { primary: '', comparison: '' };
	const comparison =
		items.find(
			(item) =>
				item.year === selected.year - 1 && item.month === selected.month,
		) ??
		items.find(
			(item) =>
				selected.month !== null &&
				item.month !== null &&
				item.to < selected.from,
		);
	return {
		primary: periodId(selected),
		comparison: comparison ? periodId(comparison) : '',
	};
}

export function breakdownValues(summary: PeriodMetrics) {
	return {
		...summary,
		valueChange: summary.valueAtEnd - summary.valueAtStart,
		investmentChange: summary.investedAtEnd - summary.investedAtStart,
	};
}

export const rows = [
	['valueAtStart', 'Počáteční hodnota', 'balance'],
	['valueAtEnd', 'Konečná hodnota', 'balance'],
	['valueChange', 'Změna hodnoty', 'flow'],
	['investedAtStart', 'Investováno na začátku', 'balance'],
	['investedAtEnd', 'Investováno na konci', 'balance'],
	['investmentChange', 'Změna investované částky', 'flow'],
	['periodProfit', 'Změna hodnoty po odečtení změny vkladů', 'amount'],
	['realizedProfit', 'Výsledek uzavřených pozic', 'amount'],
	['netDividends', 'Čisté dividendy', 'amount'],
	['totalProfit', 'Celkový výsledek', 'amount'],
	['timeWeightedReturnPercent', 'Časově vážený výnos (TWR)', 'rate'],
	['annualizedTimeWeightedReturnPercent', 'TWR ročně', 'rate'],
	['moneyWeightedReturnPercent', 'Peněžně vážený výnos (MWR)', 'rate'],
	['xirrPercent', 'XIRR ročně', 'rate'],
] as const satisfies readonly (readonly [
	keyof ReturnType<typeof breakdownValues>,
	string,
	string,
])[];

export function metricValue(
	value: number | null,
	kind: (typeof rows)[number][2],
) {
	if (value === null) return '—';
	if (kind === 'rate') return percent(value);
	return kind === 'balance' ? money(value) : change(value);
}

const points = new Intl.NumberFormat('cs-CZ', {
	signDisplay: 'exceptZero',
	maximumFractionDigits: 2,
});
export function metricDifference(
	value: number | null,
	reference: number | null,
	kind: (typeof rows)[number][2],
) {
	if (value === null || reference === null) return '—';
	const delta = value - reference;
	return kind === 'rate' ? points.format(delta) + ' p. b.' : change(delta);
}

export function rankedAssets(items: PeriodAsset[], order: 'best' | 'worst') {
	return items.slice().sort((a, b) => {
		if (a.contribution === null) return b.contribution === null ? 0 : 1;
		if (b.contribution === null) return -1;
		return order === 'best'
			? b.contribution - a.contribution
			: a.contribution - b.contribution;
	});
}
