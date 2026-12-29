import Chart, {type ChartDataset} from "chart.js/auto";
import type {ChartRenderer} from "../chart/ChartRenderer";
import type {ChartData} from "../chart/ChartData";

const sections = {
	overview: "prehled",
	chart: "graf",
	positions: "pozice",
	dividends: "dividendy",
	valuation: "valuace",
	aiAnalysis: "ai",
};
type Tab = keyof typeof sections;
type Purchase = { date: string; price: number; quantity: number };
type Quote = { date: string; price: number };

// Match the application's currency filter (space for thousands and a decimal point).
const decimals = new Intl.NumberFormat("cs-CZ", {minimumFractionDigits: 2, maximumFractionDigits: 2});
const formatNumber = (value: number) => decimals.format(value).replace(",", ".");
const signed = (value: number) => (value > 0 ? "+" : "") + formatNumber(value);
const formatDate = (date: string) => new Date(date).toLocaleDateString("cs-CZ", {timeZone: "UTC"});
const color = "#285df5";
const purchaseColor = "#079695";

function enableKeyboard(chart: Chart<"line">, labels: string[], currency: string) {
	const canvas = chart.canvas;
	const label = canvas.getAttribute("aria-label");
	canvas.tabIndex = 0;
	canvas.setAttribute("aria-description", "Ceny procházej šipkami vlevo a vpravo. Home a End přejdou na kraj období.");
	canvas.onkeydown = event => {
		if (!["ArrowLeft", "ArrowRight", "Home", "End"].includes(event.key)) return;
		event.preventDefault();
		const {min, max} = chart.scales.x;
		const data = chart.data.datasets[0].data;
		const indices = labels.map((_, i) => i).filter(i => i >= min && i <= max && data[i] !== null);
		if (!indices.length) return;
		const current = indices.indexOf(chart.getActiveElements()[0]?.index);
		const last = indices.length - 1;
		const next = {
			Home: 0, End: last,
			ArrowLeft: current < 0 ? last : Math.max(0, current - 1),
			ArrowRight: Math.min(last, current + 1),
		}[event.key];
		const index = indices[next];
		const active = [{datasetIndex: 0, index}];
		chart.setActiveElements(active);
		const {x, y} = chart.getDatasetMeta(0).data[index];
		chart.tooltip?.setActiveElements(active, {x, y});
		chart.update("none");
		canvas.setAttribute("aria-label", `${label}, ${formatDate(labels[index])}, ${formatNumber(Number(data[index]))} ${currency}`);
	};
	canvas.onblur = () => {
		canvas.setAttribute("aria-label", label);
		chart.setActiveElements([]);
		chart.tooltip?.setActiveElements([], {x: 0, y: 0});
		chart.update("none");
	};
}

export default function stockAssetDetail(renderer: ChartRenderer) {
	let chart: Chart<"line"> | undefined;
	let element: HTMLCanvasElement;
	let history: Quote[] = [];
	let purchases: Purchase[] = [];
	let average = 0;
	let currency = "";
	let today = "";
	let disposed = false;

	return {
		currentTab: "overview" as Tab,
		days: 365,
		loading: true,
		failed: false,
		hasPrices: false,
		showAverage: true,
		showPurchases: true,
		purchaseCount: 0,
		zoomed: false,
		change: null as number | null,
		percentage: "",
		start: "",
		minimum: "",
		maximum: "",

		readTab() {
			const hash = location.hash.slice(1).replace(/^a-/, "");
			this.currentTab = (Object.keys(sections) as Tab[]).find(key => sections[key] === hash) ?? "overview";
		},
		changeTab(tab: Tab) {
			this.currentTab = tab;
			location.hash = sections[tab];
			window.scrollTo(0, 0);
		},
		async load(canvas: HTMLCanvasElement) {
			element = canvas;
			const data = canvas.dataset;
			average = Number(data.average);
			purchases = (JSON.parse(data.purchases) as Purchase[]).sort((a, b) => a.date.localeCompare(b.date));
			today = data.today;
			this.days = Number(data.days);
			this.failed = false;
			this.loading = true;
			try {
				const response = await renderer.fetchData(data.source) as ChartData;
				if (disposed) return;
				currency = response.tooltipSuffix.trim();
				history = response.labels.map((date, index) => ({date, price: response.datasets[0].data[index]}));
				this.setPeriod(this.days);
			} catch {
				this.failed = true;
			} finally {
				this.loading = false;
			}
		},
		setPeriod(days: number) {
			this.days = days;
			const from = new Date(Date.parse(today) - days * 86400000).toISOString().slice(0, 10);
			// Daily history has no intraday ticks. Use the last two available sessions for 1D.
			const quotes = days === 1 ? history.slice(-2) : history.filter(q => q.date >= from);
			const values = quotes.map(q => q.price);
			this.hasPrices = values.length > 0;
			this.purchaseCount = 0;
			this.zoomed = false;
			element.onkeydown = element.onblur = null;
			element.tabIndex = -1;
			chart?.destroy();
			chart = undefined;
			this.change = null;
			this.percentage = "";
			if (!this.hasPrices) return;

			const amount = (n: number) => `${formatNumber(n)} ${currency}`;
			this.start = amount(values[0]);
			this.minimum = amount(Math.min(...values));
			this.maximum = amount(Math.max(...values));
			if (values.length > 1) {
				this.change = values[values.length - 1] - values[0];
				if (values[0] > 0) this.percentage = signed(this.change * 100 / values[0]) + " %";
			}

			const orders = purchases.filter(p => p.date >= (days === 1 ? quotes[0].date : from) && p.date <= today);
			this.purchaseCount = orders.length;
			const byDate = new Map(quotes.map(q => [q.date, q.price]));
			const labels = [...new Set([...byDate.keys(), ...orders.map(p => p.date)])].sort();
			const datasets: ChartDataset<"line">[] = [{
				label: "Cena",
				data: labels.map(date => byDate.get(date) ?? null),
				borderWidth: 2.4,
				borderColor: color,
				fill: "origin",
				backgroundColor({chart}) {
					const gradient = chart.ctx.createLinearGradient(0, 0, 0, chart.height);
					gradient.addColorStop(0, "#285df546");
					gradient.addColorStop(1, "#285df500");
					return gradient;
				},
				spanGaps: true,
				pointRadius: labels.map(date => date === quotes[quotes.length - 1].date ? 4 : 0),
				pointBackgroundColor: color,
				pointBorderColor: "#fff",
				tension: .17,
			}];
			if (average > 0 && this.showAverage) {
				datasets.push({
					label: "Průměrný nákup", data: labels.map(() => average), borderColor: "#b87823",
					pointRadius: 0, pointHoverRadius: 0, borderDash: [6, 5], borderWidth: 1.5,
				});
			}
			if (orders.length && this.showPurchases) {
				datasets.push({
					label: "Nákup", data: orders.map(o => ({x: labels.indexOf(o.date), y: o.price})),
					parsing: false, showLine: false, pointRadius: 5, pointHoverRadius: 6, pointBorderWidth: 2.5,
					pointBorderColor: purchaseColor, pointBackgroundColor: "white", order: -1,
				});
			}

			chart = new Chart(element, {
				type: "line", data: {labels, datasets},
				options: {
					responsive: true, maintainAspectRatio: false, animation: false,
					interaction: {intersect: false, mode: "nearest", axis: "x"},
					scales: {
						x: {border: {display: false}, grid: {display: false}, ticks: {
							autoSkip: true, maxRotation: 0, maxTicksLimit: 7, autoSkipPadding: 16,
							callback: value => new Date(labels[Number(value)]).toLocaleDateString("cs-CZ", days > 90
								? {month: "short", year: "2-digit", timeZone: "UTC"}
								: {day: "numeric", month: "numeric", timeZone: "UTC"}),
						}},
						y: {position: "right", grace: "6%", border: {display: false, dash: [3, 4]}, grid: {color: "#dce4ef"}, ticks: {maxTicksLimit: 7}},
					},
					plugins: {
						legend: {display: false},
						tooltip: {callbacks: {
							title: items => formatDate(labels[items[0].parsed.x]),
							label: item => {
								const prefix = item.dataset.label === "Nákup" ? `Nákup ${orders[item.dataIndex].quantity} ks ×` : item.dataset.label;
								return `${prefix} ${amount(item.parsed.y)}`;
							},
						}},
						zoom: {
							pan: {enabled: true, modifierKey: "ctrl", mode: "x"},
							zoom: {mode: "x", drag: {enabled: true}, onZoomComplete: () => { this.zoomed = true; }},
						},
					},
				},
			});
			enableKeyboard(chart, labels, currency);
		},
		changeAmount() {
			return this.change === null ? "" : `${signed(this.change)} ${currency}`;
		},
		resetZoom() {
			chart?.resetZoom();
			this.zoomed = false;
		},
		destroy() {
			disposed = true;
			if (element) element.onkeydown = element.onblur = null;
			chart?.destroy();
		},
	};
}
