export function incomeTargets(
	earned: number,
	goal: number | null,
	milestones: number[],
) {
	const all = [
		...new Set([...milestones, goal ?? 0].filter((n) => n > 0)),
	].sort((a, b) => a - b);
	const next = all.find((n) => n > earned);
	const start = Math.max(
		0,
		Math.min(
			all.length - 5,
			next === undefined ? all.length : all.indexOf(next) - 1,
		),
	);
	return {
		all,
		visible: all.slice(start, start + 5),
		next,
		target: goal && goal > earned ? goal : next,
	};
}

export function remainingMinutes(
	earned: number,
	target: number,
	rate: number,
	days = 1,
) {
	if (rate <= 0 || days <= 0) return null;
	return (
		Math.ceil((Math.max(0, target - earned) * 60) / rate / days - 1e-8) || 0
	);
}

export function duration(minutes: number | null) {
	if (minutes === null) return '—';
	const h = Math.floor(minutes / 60),
		m = minutes % 60;
	return (
		[h ? h + ' h' : '', m ? m + ' min' : ''].filter(Boolean).join(' ') || '0 h'
	);
}
