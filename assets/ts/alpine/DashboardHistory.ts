import Chart from 'chart.js/auto';

type Point = [date: string, value: number, invested: number];
type HistoryRange = {label: string; start: number; twr: number};

const money = new Intl.NumberFormat('cs-CZ', {maximumFractionDigits: 0});
const change = new Intl.NumberFormat('cs-CZ', {maximumFractionDigits: 0, signDisplay: 'exceptZero'});
const percentage = new Intl.NumberFormat('cs-CZ', {maximumFractionDigits: 2, signDisplay: 'exceptZero'});
const axis = new Intl.NumberFormat('cs-CZ', {notation: 'compact', maximumFractionDigits: 2});
const months = ['Led', 'Úno', 'Bře', 'Dub', 'Kvě', 'Čvn', 'Čvc', 'Srp', 'Zář', 'Říj', 'Lis', 'Pro'];
const date = new Intl.DateTimeFormat('cs-CZ', {dateStyle: 'medium', timeZone: 'UTC'});

export default function dashboardHistory(data: string) {
	const {points, ranges}: {points: Point[]; ranges: HistoryRange[]} = JSON.parse(data);
	const last = points[points.length - 1];
	const initial = ranges.find(r => r.label === '1R') ?? ranges[ranges.length - 1];
	let chart: Chart<'line', number[], string> | undefined;

	function update(range: HistoryRange) {
		if (!chart) return;
		const slice = points.slice(range.start);
		chart.data.labels = slice.map(p => p[0]);
		chart.data.datasets[0].data = slice.map(p => p[1]);
		chart.data.datasets[1].data = slice.map(p => p[2]);
		chart.update('none');
	}

	return {
		ranges,
		selected: initial,

		get period() {
			return date.format(new Date(points[this.selected.start][0])) + ' – ' + date.format(new Date(last[0]));
		},

		get difference() {
			return last[1] - points[this.selected.start][1];
		},

		get amount() {
			return change.format(this.difference) + ' Kč';
		},

		get performance() {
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
							pointRadius: ctx => ctx.dataIndex === ctx.dataset.data.length - 1 ? 4 : 0,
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
