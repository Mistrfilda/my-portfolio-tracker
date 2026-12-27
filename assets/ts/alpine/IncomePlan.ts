interface Plan {
	hours: number;
	rate: number;
	goal: number | null;
	next: number | null;
	maxGoal: number;
	days: number;
	calendarDays: number;
}

const money = new Intl.NumberFormat('cs-CZ', {maximumFractionDigits: 2});
const amount = (n: number) => money.format(n) + ' Kč';

export default function incomePlan(json: string) {
	const plan: Plan = JSON.parse(json);
	const earned = plan.hours * plan.rate;
	const target = plan.goal > earned ? plan.goal : plan.next;

	return {
		plan, earned, target, amount,
		excluded: [] as number[],
		daily: plan.days > 0,
		minutes: 0,
		get days() {
			return plan.days - this.excluded.length;
		},
		get daysText() {
			return this.days + (this.days === 1 ? ' pracovní den' : this.days < 5 && this.days ? ' pracovní dny' : ' pracovních dnů');
		},
		toggleDay(index: number) {
			if (this.excluded.includes(index)) {
				this.excluded = this.excluded.filter((i: number) => i !== index);
			} else if (this.days > 1) {
				this.excluded.push(index);
			}
		},
		remaining(goal: number, days = 1) {
			return plan.rate > 0 && days ? Math.max(0, goal - earned) / plan.rate / days : null;
		},
		duration(hours: number | null) {
			if (hours === null) return '—';
			const minutes = Math.ceil(hours * 60 - 1e-8);
			const h = Math.floor(minutes / 60);
			const m = minutes % 60;
			return [h ? h + ' h' : '', m ? m + ' min' : ''].filter(Boolean).join(' ') || '0 h';
		},
		get projectedHours() {
			return this.daily ? plan.hours + this.minutes / 60 * this.days : this.minutes / 60;
		},
		get limit() {
			return this.daily ? 12 * 60 : Math.ceil(Math.max(200, plan.hours, plan.rate > 0 ? plan.maxGoal / plan.rate : 0) * 60);
		},
		setDaily(daily: boolean) {
			const total = this.projectedHours;
			this.daily = daily;
			this.minutes = Math.min(this.limit, Math.max(0, Math.round(60 * (daily ? (total - plan.hours) / this.days : total))));
		},
		estimate(goal: number | null) {
			const hours = goal === null ? 6 : this.remaining(goal, this.days);
			this.daily = this.days > 0 && hours !== null && hours > 0 && hours <= 12;
			const total = goal && plan.rate ? goal / plan.rate : plan.hours;
			this.minutes = Math.ceil((this.daily ? hours : total) * 60 - 1e-8);
		},
	};
}
