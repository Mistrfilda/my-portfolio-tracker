import Chart from 'chart.js/auto';
import type {ChartData} from '../chart/ChartData';
import type {ChartRenderer} from '../chart/ChartRenderer';

export default function portfolioGoals(root: HTMLElement, renderer: ChartRenderer) {
	const cards = Array.from(root.querySelectorAll<HTMLAnchorElement>('a[data-goal]'));
	const charts: Record<string, ChartData> = JSON.parse(root.dataset.charts);
	const initial = root.dataset.selected;
	let chart: Chart | undefined;

	function matching(filter: string) {
		return cards.filter(card => filter === 'all' || card.dataset.status === filter);
	}

	return {
		selected: initial,
		filter: 'all',
		matching,

		init() {
			this.restore();
		},

		restore() {
			const id = new URLSearchParams(location.search).get('goalId') ?? initial;
			const card = cards.find(item => item.dataset.goal === id);
			this.selected = card?.dataset.goal;
			this.filter = history.state?.goalFilter ?? card?.dataset.status ?? 'all';
			this.revealSelection();
		},

		changeFilter(filter: string) {
			const visible = matching(filter);
			if (!visible.length || filter === this.filter) return;
			this.filter = filter;
			if (!visible.some(card => card.dataset.goal === this.selected)) {
				this.select(visible[0]);
				return;
			}
			history.replaceState({...history.state, goalFilter: filter}, '');
			this.revealSelection();
		},

		select(card: HTMLAnchorElement, event?: MouseEvent) {
			if (event?.metaKey || event?.ctrlKey || event?.shiftKey || event?.altKey) return;
			event?.preventDefault();
			this.selected = card.dataset.goal;
			if (location.href !== card.href) {
				history.pushState({goalFilter: this.filter}, '', card.href);
			}
			this.revealSelection();
		},

		revealSelection() {
			requestAnimationFrame(() => {
				const card = cards.find(item => item.dataset.goal === this.selected);
				if (!card) return;
				const list = card.parentElement;
				if (card.offsetTop < list.scrollTop || card.offsetTop + card.offsetHeight > list.scrollTop + list.clientHeight) {
					list.scrollTop = card.offsetTop - (list.clientHeight - card.offsetHeight) / 2;
				}
			});
		},

		get hasChart() {
			return !!charts[this.selected];
		},

		draw(canvas: HTMLCanvasElement, id: string) {
			chart?.destroy();
			chart = undefined;
			const data = charts[id];
			if (!data) return;

			const [values, target, plan] = data.datasets;
			chart = new Chart(canvas, {
				type: 'line',
				data: {
					labels: data.labels,
					datasets: [
						{
							...values, borderColor: '#2563eb', borderWidth: 2.5,
							backgroundColor: 'rgba(37, 99, 235, .07)', fill: 'start',
							pointBackgroundColor: '#2563eb',
							pointRadius: ({dataIndex}: {dataIndex: number}) => dataIndex === data.labels.length - 1 ? 3 : 0,
						},
						{
							...plan, borderColor: '#0d9488', backgroundColor: '#0d9488',
							borderWidth: 2, pointRadius: data.labels.length === 1 ? 3 : 0,
						},
						{
							...target, borderColor: '#64748b', backgroundColor: '#64748b',
							borderWidth: 2, borderDash: [5, 5], pointRadius: data.labels.length === 1 ? 3 : 0,
						},
					],
				},
				options: {...renderer.getLineOptions(data), animation: false},
			});
		},

		resetZoom() {
			chart?.resetZoom();
		},

		destroy() {
			chart?.destroy();
		},
	};
}
