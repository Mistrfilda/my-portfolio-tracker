function normalize(value: string): string {
	return value.trim().toLocaleLowerCase('cs').normalize('NFD').replace(/\p{Diacritic}/gu, '');
}

export default function stockAiAnalysisDetail(root: HTMLElement) {
	const groups = Array.from(root.querySelectorAll<HTMLButtonElement>('[data-analysis-group]'), button => button.value);
	const rows = Array.from(root.querySelectorAll<HTMLDetailsElement>('[data-analysis-row]'), element => ({
		id: element.id,
		group: element.dataset.group ?? '',
		action: element.dataset.action,
		name: normalize(element.dataset.company ?? ''),
	}));

	return {
		tab: root.dataset.initialTab ?? 'companies',
		search: '',
		group: groups[0] ?? rows[0]?.group ?? '',
		groupCounts: {} as Record<string, number>,
		action: '',
		matchingIds: new Set<string>(),

		get activeGroup() {
			// A temporary filter must not replace the user's preferred group.
			if (this.groupCounts[this.group]) return this.group;
			return groups.find(group => this.groupCounts[group]) ?? this.group;
		},

		init() {
			this.filter();
			this.openLinkedAnalysis();
		},

		filter(search = '', action = '') {
			this.search = search;
			this.action = action;
			const query = normalize(search);
			const matches = new Set<string>();
			const counts: Record<string, number> = {};
			for (const row of rows) {
				if ((action && row.action !== action) || !row.name.includes(query)) continue;
				matches.add(row.id);
				counts[row.group] = (counts[row.group] ?? 0) + 1;
			}
			this.groupCounts = counts;
			this.matchingIds = matches;
		},

		setAction(value: string) {
			this.tab = 'companies';
			this.filter('', value);
		},

		openLinkedAnalysis() {
			const id = window.location.hash.slice(1);
			if (!id.startsWith('analysis-')) return;
			const detail = document.getElementById(id);
			if (!(detail instanceof HTMLDetailsElement) || !root.contains(detail) || !detail.dataset.group) return;
			this.group = detail.dataset.group;
			this.setAction('');
			detail.open = true;
			requestAnimationFrame(() => {
				detail.querySelector('summary')?.focus({preventScroll: true});
				detail.scrollIntoView({block: 'start'});
			});
		},
	};
}
