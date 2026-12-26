import Chart from 'chart.js/auto';

type Point = [date: string, value: number, invested: number];
type HistoryRange = {label: string; twr: number | null} & ({start: number} | {days: Point[]});

const money = new Intl.NumberFormat('cs-CZ', {maximumFractionDigits: 0});
const change = new Intl.NumberFormat('cs-CZ', {maximumFractionDigits: 0, signDisplay: 'exceptZero'});
const percentage = new Intl.NumberFormat('cs-CZ', {maximumFractionDigits: 2, signDisplay: 'exceptZero'});
const axis = new Intl.NumberFormat('cs-CZ', {notation: 'compact', maximumFractionDigits: 2});
const months = ['Led', 'Úno', 'Bře', 'Dub', 'Kvě', 'Čvn', 'Čvc', 'Srp', 'Zář', 'Říj', 'Lis', 'Pro'];
const date = new Intl.DateTimeFormat('cs-CZ', {dateStyle: 'medium', timeZone: 'UTC'});

export default function dashboardHistory(data: string) {
	const {points, ranges}: {points: Point[]; ranges: HistoryRange[]} = JSON.parse(data);
	const initial = ranges.find(r => r.label === '1R') ?? ranges[ranges.length - 1];
	let chart: Chart<'line', number[], string> | undefined;
	let daily = false;

	function series(range: HistoryRange) {
		return 'days' in range ? range.days : points.slice(range.start);
	}

	function update(range: HistoryRange) {
		if (!chart) return;
		daily = 'days' in range;
		const slice = series(range);
		chart.data.labels = slice.map(p => p[0]);
		chart.data.datasets[0].data = slice.map(p => p[1]);
		chart.data.datasets[1].data = slice.map(p => p[2]);
		chart.update('none');
	}

	return {
		ranges,
		selected: initial,

		get period() {
			const data = series(this.selected);
			return date.format(new Date(data[0][0])) + ' – ' + date.format(new Date(data[data.length - 1][0]));
		},

		get difference() {
			const data = series(this.selected);
			return data[data.length - 1][1] - data[0][1];
		},

		get amount() {
			return change.format(this.difference) + ' Kč';
		},

		get performance() {
			if (this.selected.twr === null) return 'TWR —';
			return 'TWR ' + percentage.format(this.selected.twr) + ' %';
		},

		select(range: HistoryRange) {
			this.selected = range;
			update(range);
		},

		draw(canvas: HTMLCanvasElement) {
			chart = new Chart(canvas, {
				type: 'line',
				data: {
					labels: [],
					datasets: [
						{
							label: 'Hodnota', data: [], borderColor: '#2563eb', borderWidth: 3,
							fill: 'start',
							pointRadius: ctx => {
								if (ctx.dataIndex === ctx.dataset.data.length - 1) return 4;
								return daily && ctx.dataset.data.length <= 8 ? 3 : 0;
							},
							pointBackgroundColor: '#2563eb', pointBorderColor: '#fff', pointBorderWidth: 2,
							backgroundColor: ({chart}) => {
								const area = chart.chartArea;
								if (!area) return 'transparent';
								const gradient = chart.ctx.createLinearGradient(0, area.top, 0, area.bottom);
								gradient.addColorStop(0, 'rgba(37, 99, 235, .19)');
								gradient.addColorStop(1, 'rgba(37, 99, 235, 0)');
								return gradient;
							},
						},
						{
							label: 'Investováno', data: [], borderColor: '#94a3b8', borderWidth: 2,
							borderDash: [5, 5], backgroundColor: '#94a3b8',
						},
					],
				},
				options: {
					responsive: true, maintainAspectRatio: false, animation: false,
					interaction: {intersect: false, mode: 'index'},
					elements: {point: {radius: 0, hoverRadius: 4}, line: {borderJoinStyle: 'round'}},
					plugins: {
						legend: {display: false},
						tooltip: {
							callbacks: {
								title: items => date.format(new Date(items[0].label)),
								label: item => item.dataset.label + '  ' + money.format(item.parsed.y) + ' Kč',
							},
						},
					},
					scales: {
						x: {
							grid: {display: false}, border: {display: false},
							ticks: {
								autoSkip: true, maxTicksLimit: 9, maxRotation: 0, autoSkipPadding: 20,
								color: '#64748b',
								callback(value) {
									const point = new Date(this.getLabelForValue(Number(value)));
									if (daily) return point.getUTCDate() + '. ' + (point.getUTCMonth() + 1) + '.';
									return months[point.getUTCMonth()] + ' ' + point.getUTCFullYear();
								},
							},
						},
						y: {
							border: {display: false, dash: [3, 4]}, grid: {color: '#e2e8f0', drawTicks: false},
							ticks: {padding: 8, maxTicksLimit: 6, color: '#64748b', callback: v => axis.format(Number(v))},
						},
					},
				},
			});
			// Reading reactive state during x-init would cause the parent x-html to render again.
			update(initial);
		},

		destroy() {
			chart?.destroy();
		},
	};
}
