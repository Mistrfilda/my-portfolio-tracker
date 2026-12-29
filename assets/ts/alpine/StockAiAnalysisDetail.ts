function normalize(value: string): string {
	return value.trim().toLocaleLowerCase('cs').normalize('NFD').replace(/\p{Diacritic}/gu, '');
}

export default function stockAiAnalysisDetail(root: HTMLElement) {
	const rows = Array.from(root.querySelectorAll<HTMLDetailsElement>('[data-analysis-row]'), element => ({
		id: element.id,
		group: element.dataset.group,
		action: element.dataset.action,
		name: normalize(element.dataset.company ?? ''),
	}));

	return {
		tab: root.dataset.initialTab ?? 'companies',
		search: '',
		group: '',
		action: '',
		visibleIds: new Set<string>(),

		init() {
			this.filter();
			this.openLinkedAnalysis();
		},

		filter() {
			const query = normalize(this.search);
			const matches = rows.filter(row =>
				(!this.group || row.group === this.group)
				&& (!this.action || row.action === this.action)
				&& row.name.includes(query),
			);
			this.visibleIds = new Set(matches.map(row => row.id));
		},

		setAction(value: string) {
			this.tab = 'companies';
			this.group = '';
			this.search = '';
			this.action = value;
			this.filter();
		},

		openLinkedAnalysis() {
			const id = window.location.hash.slice(1);
			if (!id.startsWith('analysis-')) return;
			const detail = document.getElementById(id);
			if (!(detail instanceof HTMLDetailsElement) || !root.contains(detail)) return;
			this.setAction('');
			detail.open = true;
			requestAnimationFrame(() => {
				detail.querySelector('summary')?.focus({preventScroll: true});
				detail.scrollIntoView({block: 'start'});
			});
		},
	};
}
