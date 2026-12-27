export const monthNames = [
	'Leden',
	'Únor',
	'Březen',
	'Duben',
	'Květen',
	'Červen',
	'Červenec',
	'Srpen',
	'Září',
	'Říjen',
	'Listopad',
	'Prosinec',
];

export function hours(value: number) {
	return value.toLocaleString('cs-CZ', { maximumFractionDigits: 2 }) + ' h';
}
