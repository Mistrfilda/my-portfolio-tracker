type PurchaseHighlight = {position: string; indices: number[]};

export default function stockPositionDetail() {
	return {
		purchasesOpen: true,
		preview: null as PurchaseHighlight | null,
		selection: null as PurchaseHighlight | null,

		get activePurchases(): number[] {
			return (this.preview ?? this.selection)?.indices ?? [];
		},

		get markerPosition(): string {
			return (this.preview ?? this.selection)?.position ?? '0%';
		},

		selectPurchase(marker: HTMLButtonElement, index: number) {
			this.preview = null;
			this.selection = this.selection?.indices[0] === index ? null : {position: marker.style.left, indices: [index]};
		},

		clearPurchases() {
			this.preview = null;
			this.selection = null;
		},

		inspectPurchase(marker: HTMLButtonElement, rowIndex?: number) {
			const position = marker.style.left;
			if (rowIndex !== undefined) {
				this.preview = {position, indices: [rowIndex]};
				return;
			}

			// A marker can cover several prices, while a table row always identifies one purchase.
			const {left, right} = marker.getBoundingClientRect();
			const markers = marker.parentElement.querySelectorAll('button');
			const indices = Array.from(markers).flatMap((button, index) => {
				const bounds = button.getBoundingClientRect();
				const center = bounds.left + bounds.width / 2;
				return center >= left && center <= right ? [index] : [];
			});
			this.preview = {position, indices};
		}
	};
}
