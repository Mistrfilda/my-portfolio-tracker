const normalize = (text: string) => text.normalize('NFD').replace(/\p{M}/gu, '').replace(/\s/g, '').replace(/,/g, '.').toLowerCase();
const money = new Intl.NumberFormat('cs-CZ', {minimumFractionDigits: 2, maximumFractionDigits: 2});

function accountDonut(root: HTMLElement) {
	const accounts = Array.from(root.querySelectorAll<HTMLElement>('[data-spending]'));
	const amounts = accounts.map(el => Number(el.dataset.spending));
	const total = amounts.reduce((a, b) => a + b, 0);
	if (!total || amounts.some(n => n < 0)) return '';
	let start = 0;
	const stops = amounts.map((n, i) => {
		const end = start + n / total * 100;
		const stop = `${accounts[i].dataset.color} ${start}% ${end}%`;
		start = end;
		return stop;
	});
	return 'conic-gradient(' + stops.join(',') + ')';
}

export default function expensePayments(root: HTMLElement) {
	const groups = Array.from(root.querySelectorAll<HTMLElement>('[data-category-id]'), group => ({
		id: group.dataset.categoryId,
		name: group.dataset.categoryName,
		rows: Array.from(group.querySelectorAll<HTMLTableRowElement>('tr[data-account]')),
	}));
	const ledger = root.querySelector<HTMLElement>('.fin-ledger');
	const searchable = new WeakMap<HTMLTableRowElement, string>();

	return {
		donut: accountDonut(root),
		query: '',
		account: '',
		total: '',
		count: 0,
		summaries: {} as Record<string, {count: number; total: string}>,
		filter(query: string, account: string) {
			const needle = normalize(query);
			let count = 0;
			let sum = 0;
			const summaries: typeof this.summaries = {};
			for (const group of groups) {
				let subtotal = 0;
				let matches = 0;
				for (const row of group.rows) {
					if (needle && !searchable.has(row)) {
						searchable.set(row, normalize(group.name + row.textContent + row.dataset.amount));
					}
					row.hidden = !!((account && row.dataset.account !== account) || (needle && !searchable.get(row).includes(needle)));
					if (!row.hidden) {
						subtotal += Number(row.dataset.amount);
						matches++;
					}
				}
				summaries[group.id] = {count: matches, total: money.format(subtotal) + ' Kč'};
				sum += subtotal;
				count += matches;
			}
			this.summaries = summaries;
			this.count = count;
			this.total = money.format(sum) + ' Kč';
		},
		showPayments(account = '') {
			this.account = account;
			this.query = '';
			ledger.scrollIntoView();
		},
		showCategory(id: number) {
			this.account = '';
			this.query = '';
			requestAnimationFrame(() => {
				const button = ledger.querySelector<HTMLButtonElement>(`[data-category-id="${id}"] > button`);
				if (!button) return;
				if (button.getAttribute('aria-expanded') !== 'true') button.click();
				button.scrollIntoView({block: 'start'});
				button.focus({preventScroll: true});
			});
		},
	};
}
