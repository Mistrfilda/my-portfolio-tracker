import Chart from 'chart.js/auto';

type Series = (number | null)[];
interface History {
	year: number;
	month: number | null;
	months: number;
	current: Series;
	previous: Series;
	hours?: Series;
	previousHours?: Series;
	investments?: number[];
	previousInvestments?: number[];
}

const labels = ['Led', 'Úno', 'Bře', 'Dub', 'Kvě', 'Čvn', 'Čvc', 'Srp', 'Zář', 'Říj', 'Lis', 'Pro'];
const months = ['Leden', 'Únor', 'Březen', 'Duben', 'Květen', 'Červen', 'Červenec', 'Srpen', 'Září', 'Říjen', 'Listopad', 'Prosinec'];
const currency = new Intl.NumberFormat('cs-CZ', {maximumFractionDigits: 0});
const hours = new Intl.NumberFormat('cs-CZ', {maximumFractionDigits: 2});
const percent = new Intl.NumberFormat('cs-CZ', {maximumFractionDigits: 1, signDisplay: 'exceptZero'});
const compact = new Intl.NumberFormat('cs-CZ', {notation: 'compact', maximumFractionDigits: 1});
const format = (n: number | null, time = false) => n == null ? '—' : time ? hours.format(n) + ' h' : currency.format(n) + ' Kč';

export default function financeTrend(json: string) {
	const data: History = JSON.parse(json);
	const spending = !!data.investments;
	const year = data.year;
	let chart: Chart<'bar' | 'line', Series, string> | undefined;

	function values(previous: boolean, alternate: boolean): Series {
		const amounts = previous ? data.previous : data.current;
		if (!alternate) return amounts;
		if (!spending) return previous ? data.previousHours : data.hours;
		const investment = previous ? data.previousInvestments : data.investments;
		return amounts.map((n, i) => n + investment[i]);
	}

	function summary(series: Series) {
		const slice = series.slice(0, data.months);
		if (!slice.some(n => n !== null)) return null;
		const sum = slice.reduce((a, n) => a + (n ?? 0), 0);
		return spending ? sum / data.months : sum;
	}

	return {
		index: (data.month ?? 0) - 1,
		alternate: false,
		get current() {
			return values(false, this.alternate);
		},
		get previous() {
			return values(true, this.alternate);
		},
		get result() {
			return format(summary(this.current), !spending && this.alternate);
		},
		get change() {
			const before = summary(this.previous);
			if (!before) return '';
			return percent.format((summary(this.current) - before) / Math.abs(before) * 100) + ' % proti ' + (year - 1);
		},
		get selection() {
			const time = !spending && this.alternate;
			const month = months[this.index];
			return [
				{title: month + ' ' + year, value: format(this.current[this.index], time)},
				{title: month + ' ' + (year - 1), value: format(this.previous[this.index], time)},
				{title: time ? 'Výdělek' : 'Hodiny', value: format(values(false, !time)[this.index], !time)},
			].slice(0, spending ? 2 : 3);
		},
		get extremes() {
			const amounts = this.current.slice(0, data.months);
			return [Math.min(...amounts), Math.max(...amounts)].map((value, i) => {
				const index = amounts.indexOf(value);
				return {index, title: (i ? 'Maximum' : 'Minimum') + ' · ' + labels[index], value: format(value)};
			});
		},
		select(index: number) {
			if (spending) {
				document.getElementById('expense-month-' + (index + 1))?.click();
			} else {
				this.index = Math.min(11, Math.max(0, index));
			}
		},
		draw(canvas: HTMLCanvasElement, alternate: boolean) {
			this.alternate = alternate;
			const selected = this.index;
			const time = !spending && alternate;
			const barColor = (normal: string, muted: string) => labels.map((_, i) => selected < 0 || i === selected ? normal : muted);
			const short = (v: number) => compact.format(v) + (time ? ' h' : '');
			chart?.destroy();
			chart = new Chart<'bar' | 'line', Series, string>(canvas, {
				type: spending ? 'bar' : 'line',
				data: {
					labels,
					datasets: spending ? [
						{
							label: 'Bez investic', data: data.current.slice(0, data.months),
							backgroundColor: barColor('#3468ee', '#9eb9f9'), borderRadius: 5, maxBarThickness: 42,
						},
						{
							label: 'Investice', data: data.investments.slice(0, data.months), hidden: !alternate,
							backgroundColor: barColor('#22b692', '#96dfcb'), borderRadius: 5, maxBarThickness: 42,
						},
					] : [
						{
							label: String(year), data: values(false, alternate), borderColor: '#245ee7', borderWidth: 3,
							pointRadius: ctx => ctx.dataIndex === selected ? 5 : 3, pointBorderWidth: 2,
							pointBackgroundColor: ctx => ctx.dataIndex === selected ? '#245ee7' : 'white',
							tension: .3, fill: 'start',
							backgroundColor: ({chart}: {chart: Chart}) => {
								const area = chart.chartArea;
								if (!area) return 'transparent';
								const fill = chart.ctx.createLinearGradient(0, area.top, 0, area.bottom);
								fill.addColorStop(0, 'rgba(49, 112, 248, .24)');
								fill.addColorStop(1, 'rgba(49, 112, 248, 0)');
								return fill;
							},
						},
						{
							label: String(year - 1), data: values(true, alternate), borderColor: '#99aecb',
							backgroundColor: '#99aecb', borderWidth: 2, borderDash: [5, 5], pointRadius: 0, tension: .3,
						},
					],
				},
				options: {
					animation: false, maintainAspectRatio: false, responsive: true,
					interaction: {intersect: false, mode: 'index', axis: 'x'},
					onClick: (_, elements) => {
						if (elements.length) this.select(elements[0].index);
					},
					scales: {
						x: {
							stacked: spending, offset: true, border: {display: false}, grid: {display: false},
							ticks: {maxRotation: 0, autoSkip: false, font: ctx => ({size: ctx.chart.width < 420 ? 9 : 11}),
								color: ctx => ctx.index === selected ? '#164fd7' : '#52637b'},
						},
						y: {
							stacked: spending, beginAtZero: true, border: {display: false, dash: [3, 4]},
							grid: {color: '#e2e8f0', drawTicks: false},
							ticks: {padding: 5, maxTicksLimit: 5, font: {size: 10}, callback: v => short(Number(v))},
						},
					},
					plugins: {
						legend: {display: false},
						tooltip: {callbacks: {
							title: items => months[items[0].dataIndex] + (spending ? ' ' + year : ''),
							label: item => item.dataset.label + '   ' + format(item.parsed.y, time),
							footer: items => spending && alternate ? 'Celkem   ' + format(this.current[items[0].dataIndex]) : '',
						}},
					},
				},
			});
		},
		destroy() {
			chart?.destroy();
		},
	};
}
