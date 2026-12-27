export function today() {
	const now = new Date();
	return [
		now.getFullYear(),
		String(now.getMonth() + 1).padStart(2, '0'),
		String(now.getDate()).padStart(2, '0'),
	].join('-');
}

export function decimal(value: string, allowZero = false) {
	const raw = value.trim();
	if (!/^\d+(?:[,.]\d+)?$/.test(raw)) return null;
	const n = Number(raw.replace(',', '.'));
	return n <= 999_999_999_999_999 && (allowZero ? n >= 0 : n > 0) ? n : null;
}
