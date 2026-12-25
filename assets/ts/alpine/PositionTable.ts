const preferenceKey = 'stock-positions.open.hidden-columns.v1';
const yieldColorsKey = 'stock-positions.open.yield-colors';

function loadYieldColors(): boolean {
	try {
		return localStorage.getItem(yieldColorsKey) !== 'off';
	} catch {
		return true;
	}
}

function normalized(text: string): string {
	return text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().trim();
}

function loadColumns(): number[] {
	try {
		const stored: unknown = JSON.parse(localStorage.getItem(preferenceKey) ?? '[]');
		if (Array.isArray(stored)) {
			return [...new Set(stored.filter(index => Number.isInteger(index) && index >= 0 && index < 10))];
		}
	} catch {
		// Storage may be disabled or contain an outdated preference.
	}
	return [];
}

export default function positionTable(mode: 'open' | 'closed', initialColumn: number) {
	return {
		table: null as HTMLTableElement | null,
		query: '',
		outcome: '',
		menuOpen: false,
		hiddenColumns: mode === 'open' ? loadColumns() : [],
		yieldColors: mode === 'open' && loadYieldColors(),
		column: initialColumn,
		descending: true,

		matches(row: HTMLElement): boolean {
			return (!this.outcome || row.dataset.outcome === this.outcome)
				&& normalized(row.dataset.search ?? '').includes(normalized(this.query));
		},

		get count(): number {
			return this.table ? Array.from(this.table.tBodies).filter(row => this.matches(row)).length : 0;
		},

		visible(index: number): boolean {
			return !this.hiddenColumns.includes(index);
		},

		toggleYieldColors(): void {
			this.yieldColors = !this.yieldColors;
			try {
				localStorage.setItem(yieldColorsKey, this.yieldColors ? 'on' : 'off');
			} catch {
				// Changes still apply to this view.
			}
		},

		saveColumns(hidden: number[]): void {
			this.hiddenColumns = hidden;
			try {
				localStorage.setItem(preferenceKey, JSON.stringify(hidden));
			} catch {
				// Changes still apply to this view.
			}
		},

		toggleColumn(index: number): void {
			this.saveColumns(this.visible(index)
				? [...this.hiddenColumns, index]
				: this.hiddenColumns.filter((column: number) => column !== index));
		},

		sortOrder(index: number): string {
			return this.column !== index ? 'none' : (this.descending ? 'descending' : 'ascending');
		},

		sort(index: number): void {
			if (!this.table) {
				return;
			}
			const rows = Array.from<HTMLTableSectionElement>(this.table.tBodies);
			this.descending = this.column === index ? !this.descending : index !== 0;
			this.column = index;
			const direction = this.descending ? -1 : 1;
			rows.sort((left, right) => {
				const a = left.rows[0].cells[index].dataset;
				const b = right.rows[0].cells[index].dataset;
				const unit = (a.unit ?? '').localeCompare(b.unit ?? '', 'cs');
				if (unit !== 0) {
					return unit;
				}
				if (a.sort === undefined || b.sort === undefined) {
					return Number(a.sort === undefined) - Number(b.sort === undefined);
				}
				return direction * (index === 0 || (mode === 'open' && index === 1)
					? a.sort.localeCompare(b.sort, 'cs')
					: Number(a.sort) - Number(b.sort));
			});
			// Each company and its expandable detail form a single row group.
			for (const row of rows) {
				this.table.insertBefore(row, this.table.tFoot);
			}
			this.table.parentElement?.scrollTo({top: 0});
		},
	};
}
