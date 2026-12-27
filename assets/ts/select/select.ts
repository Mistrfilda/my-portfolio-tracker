const selects = document.querySelectorAll<HTMLSelectElement>('.tom-select-selector');

if (selects.length > 0) {
	void import('tom-select/popular').then(({default: TomSelect}) => {
		for (const select of selects) {
			new TomSelect(select, {plugins: ['remove_button']});
		}
	});
}
