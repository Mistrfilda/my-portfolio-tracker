export default function oneTimeCode(root: HTMLElement) {
	const input = root.querySelector<HTMLInputElement>('input[data-otp]')!;

	return {
		recovery: input.dataset.otp === 'recovery',
		slot: 0,
		pasteError: false,

		init() {
			this.configure();
			this.selectSlot();
		},

		configure() {
			input.maxLength = this.recovery ? 24 : 6;
			input.inputMode = this.recovery ? 'text' : 'numeric';
			input.autocomplete = this.recovery ? 'off' : 'one-time-code';
			input.setAttribute('aria-describedby', input.id + '-message' + (this.recovery ? ' ' + input.id + '-hint' : ''));
			if (this.recovery) {
				input.removeAttribute('pattern');
			} else {
				input.pattern = '[0-9]{6}';
			}
		},

		toggle() {
			input.value = '';
			window.LiveForm.removeError(input);
			this.pasteError = false;
			this.recovery = !this.recovery;
			this.configure();
			this.selectSlot();
			input.focus();
		},

		selectSlot() {
			this.slot = Math.min(input.selectionStart ?? input.value.length, 5);
		},

		onInput() {
			this.pasteError = false;
			if (input.classList.contains('form-input-error')) {
				window.LiveForm.removeError(input);
			}
			if (!this.recovery) {
				const digits = input.value.replace(/[^0-9]/g, '').slice(0, 6);
				if (digits !== input.value) {
					const cursor = input.value.slice(0, input.selectionStart ?? 0).replace(/[^0-9]/g, '').length;
					input.value = digits;
					input.setSelectionRange(cursor, cursor);
				}
				this.selectSlot();
			}
		},

		paste(event: ClipboardEvent) {
			if (this.recovery || !event.clipboardData) {
				return;
			}

			// Handle grouped codes before the browser applies maxlength to the pasted text.
			const text = event.clipboardData.getData('text/plain').trim();
			if (/^[0-9]{1,5}$/.test(text)) {
				return;
			}

			event.preventDefault();
			const digits = text.replace(/[\s-]/g, '');
			if (!/^[0-9]{6}$/.test(digits)) {
				this.pasteError = true;
				return;
			}

			input.value = digits;
			input.dispatchEvent(new Event('input', {bubbles: true}));
		},
	};
}
