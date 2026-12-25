type Matrix = Record<number, Record<number, number[]>>;

const decimals = new Intl.NumberFormat('cs-CZ', {maximumFractionDigits: 1, signDisplay: 'exceptZero'});
const money = new Intl.NumberFormat('cs-CZ', {maximumFractionDigits: 0});

export default function performanceMap(data: string) {
	const years: Matrix = JSON.parse(data);
	const newest = Math.max(...Object.keys(years).map(Number));
	const latest = (year: number) => Math.max(...Object.keys(years[year]).map(Number));
	const months = Object.values(years).flatMap(year => Object.entries(year)
		.filter(([month]) => month !== '0').map(([, values]) => values));
	const maxima = [0, 1, 2].map(key => Math.max(0, ...months.map(row => Math.abs(row[key]))));

	return {
		year: newest,
		month: latest(newest),
		metric: 0,
		view: 'map',

		select(year: number, month: number): void {
			this.year = year;
			this.month = month;
		},

		changeYear(year: number): void {
			this.select(year, years[year][this.month] ? this.month : latest(year));
		},

		label(year: number, month: number): string {
			const n = years[year][month]?.[this.metric];
			if (n === undefined) {
				return '—';
			}
			if (this.metric === 2) {
				return money.format(n);
			}
			return this.metric === 0 ? decimals.format(n) + ' %' : decimals.format(n / 1000);
		},

		color(year: number, month: number): string {
			const n = years[year][month]?.[this.metric];
			if (n === undefined || n === 0) {
				return 'bg-gray-50 text-gray-500';
			}
			const level = Math.abs(n) / maxima[this.metric];
			if (this.metric === 2) {
				return level > .66 ? 'bg-blue-600 text-white' : level > .33 ? 'bg-blue-200 text-blue-950' : 'bg-blue-50 text-blue-800';
			}
			if (n < 0) {
				return level > .66 ? 'bg-red-300 text-red-950' : level > .33 ? 'bg-red-200 text-red-950' : 'bg-red-50 text-red-800';
			}
			return level > .66 ? 'bg-emerald-400 text-emerald-950' : level > .33 ? 'bg-emerald-200 text-emerald-950' : 'bg-emerald-50 text-emerald-800';
		},

		bar(month: number): Record<string, string> {
			const n = years[this.year][month]?.[this.metric] ?? 0;
			const height = Math.abs(n) / (maxima[this.metric] || 1) * (this.metric === 2 ? 100 : 50);
			return {
				height: height + '%',
				bottom: (this.metric === 2 ? 0 : 50 - (n < 0 ? height : 0)) + '%',
				backgroundColor: this.metric === 2 ? '#2563eb' : (n < 0 ? '#f87171' : '#10b981'),
			};
		},

		available(month: number): boolean {
			return Boolean(years[this.year][month]);
		},
	};
}
