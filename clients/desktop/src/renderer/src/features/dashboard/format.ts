import type { Currency } from '../../../../shared/dashboard';

export const months = [
	'Led',
	'Úno',
	'Bře',
	'Dub',
	'Kvě',
	'Čvn',
	'Čvc',
	'Srp',
	'Zář',
	'Říj',
	'Lis',
	'Pro',
];

export function money(
	value: number,
	currency: Currency = 'CZK',
	decimals = 0,
): string {
	return new Intl.NumberFormat('cs-CZ', {
		style: 'currency',
		currency,
		minimumFractionDigits: decimals,
		maximumFractionDigits: decimals,
	}).format(value);
}

export function percent(
	value: number | null,
	signed = true,
	decimals = 2,
): string {
	if (value === null) return '—';
	return new Intl.NumberFormat('cs-CZ', {
		style: 'percent',
		maximumFractionDigits: decimals,
		signDisplay: signed ? 'exceptZero' : 'auto',
	}).format(value / 100);
}

export function unitPrice(value: number, currency: Currency) {
	return money(
		value,
		currency,
		value > 0 && value < 1
			? Math.min(12, 3 - Math.floor(Math.log10(value)))
			: 2,
	);
}

const difference = new Intl.NumberFormat('cs-CZ', {
	style: 'currency',
	currency: 'CZK',
	maximumFractionDigits: 0,
	signDisplay: 'exceptZero',
});

export function change(value: number): string {
	return difference.format(value);
}

export function tint(value: number | null): string {
	return value === null || value === 0
		? 'bg-muted text-muted-foreground'
		: value > 0
			? 'bg-positive/10 text-positive'
			: 'bg-negative/10 text-negative';
}

export function date(value: string | null): string {
	if (value === null) return '—';
	return new Intl.DateTimeFormat('cs-CZ', {
		day: 'numeric',
		month: 'numeric',
		year: 'numeric',
		timeZone: 'UTC',
	}).format(new Date(value + 'T00:00:00Z'));
}

export function dateTime(value: string): string {
	return new Intl.DateTimeFormat('cs-CZ', {
		dateStyle: 'short',
		timeStyle: 'short',
	}).format(new Date(value));
}

export function tone(value: number | null): string {
	return value === null || value === 0
		? 'text-muted-foreground'
		: value > 0
			? 'text-positive'
			: 'text-negative';
}
