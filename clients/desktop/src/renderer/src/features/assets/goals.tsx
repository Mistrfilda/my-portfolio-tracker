import { useCallback, useState } from 'react';
import {
	CalendarDays,
	Check,
	CircleCheck,
	Clock,
	Target,
	X,
} from 'lucide-react';
import type { GoalOverview, GoalProgress } from '../../../../shared/assets';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { date, dateTime, money, months, percent } from '../dashboard/format';
import { goalPeriod, labels } from '../dashboard/goal-period';
import { Empty, Panel, Segments } from '../dashboard/section';
import { Metric } from '../dashboard/totals';
import { ReportLayout } from '../reports/report-layout';
import { useResource } from '../reports/use-report';
import { BalanceChart } from './balance-chart';
import { Figures } from './summary';

const filters = [
	{ value: 'all', label: 'Vše' },
	{ value: 'active', label: 'Aktivní' },
	{ value: 'closed', label: 'Uzavřené' },
	{ value: 'planned', label: 'Plánované' },
] as const;
type Filter = (typeof filters)[number]['value'];
interface MonthSelection {
	name: string;
	index: number;
}

export default function Goals() {
	const [choice, setChoice] = useState<{
		year: number;
		years: number[];
	} | null>(null);
	const year = choice?.year ?? null;
	const report = useResource(
		useCallback(() => window.desktop!.reports.goalOverview(year), [year]),
	);
	const data = report.view?.data;
	const years = data?.years ?? choice?.years ?? [];
	return (
		<ReportLayout
			title="Cíle portfolia"
			{...report}
			controls={
				years.length > 0 && (
					<>
						<label className="flex items-center gap-3 text-sm font-medium">
							Rok ukončení
							<select
								className="rounded-lg border bg-card px-3 py-2"
								value={data?.year ?? year ?? ''}
								onChange={(event) =>
									setChoice({ year: Number(event.target.value), years })
								}
							>
								{years
									.slice()
									.sort((a, b) => b - a)
									.map((y) => (
										<option key={y}>{y}</option>
									))}
							</select>
						</label>
						<span className="text-xs text-muted-foreground">
							Úspěšnost vychází pouze z uzavřených cílů.
						</span>
					</>
				)
			}
		>
			{data &&
				(data.items.length ? (
					<Overview key={data.year} data={data} />
				) : (
					<Empty>Pro rok {data.year} zatím nemáte žádné cíle.</Empty>
				))}
		</ReportLayout>
	);
}

function Overview({ data }: { data: GoalOverview }) {
	const { results, annualResults, items } = data;
	const [filter, setFilter] = useState<Filter>('all');
	const [month, setMonth] = useState<MonthSelection | null>(null);
	const [selected, setSelected] = useState('');
	const group = month && data.monthly.find((g) => g.name === month.name);
	const ids = month && group && new Set(group.months[month.index]);
	const visible = items.filter((item) =>
		ids ? ids.has(item.goal.id) : filter === 'all' || item.status === filter,
	);
	const current =
		visible.find((item) => item.goal.id === selected) ??
		visible.find((item) => item.status === 'active') ??
		visible.find((item) => item.history.length) ??
		visible[0];
	return (
		<>
			<div className="grid grid-cols-3 gap-3 xl:gap-4">
				<Metric
					label="Aktivní cíle"
					icon={Target}
					value={String(results.active)}
					caption={'Na cíli nebo výše · ' + results.activeAboveTarget}
				/>
				<Metric
					label="Úspěšnost"
					icon={CircleCheck}
					value={percent(results.successRate, false, 1)}
					caption={
						results.closed === 0
							? 'Zatím žádný uzavřený cíl'
							: 'Splněno ' +
								results.successful +
								' z ' +
								results.closed +
								' uzavřených'
					}
					iconColor="bg-positive/10 text-positive"
				/>
				<Metric
					label="Celoroční cíle"
					icon={CalendarDays}
					value={String(
						items.filter((item) => goalPeriod(item.goal) === 'yearly').length,
					)}
					caption={
						'Aktivní ' +
						annualResults.active +
						(annualResults.closed
							? ' · splněno ' +
								annualResults.successful +
								' z ' +
								annualResults.closed
							: ' · zatím bez výsledku')
					}
					iconColor="bg-chart-2/10 text-chart-2"
				/>
			</div>
			{data.monthly.length > 0 && (
				<Calendar
					data={data}
					selected={month}
					onSelect={(next) => {
						setMonth(next);
						setFilter('all');
						setSelected('');
					}}
				/>
			)}
			<div className="grid items-start gap-4 min-[1260px]:grid-cols-[minmax(0,4fr)_minmax(0,6fr)]">
				<Panel
					title="Přehled cílů"
					caption={visible.length + ' / ' + items.length}
				>
					<div className="mb-3">
						{month && ids ? (
							<Button
								size="sm"
								variant="outline"
								className="max-w-full"
								onClick={() => setMonth(null)}
								aria-label="Zrušit filtr měsíce"
							>
								<span className="truncate">
									{month.name} · {months[month.index]}
								</span>
								<X aria-hidden="true" />
							</Button>
						) : (
							<Segments
								label="Stav cíle"
								options={filters}
								value={filter}
								onChange={(next) => {
									setFilter(next);
									setSelected('');
								}}
							/>
						)}
					</div>
					{current ? (
						<div className="grid max-h-[28rem] gap-2 overflow-y-auto">
							{visible.map((item) => (
								<GoalRow
									key={item.goal.id}
									item={item}
									active={current === item}
									onClick={() => setSelected(item.goal.id)}
								/>
							))}
						</div>
					) : (
						<Empty>Tomuto filtru neodpovídají žádné cíle.</Empty>
					)}
				</Panel>
				{current && <GoalDetail item={current} />}
			</div>
		</>
	);
}

function status(item: GoalProgress) {
	if (item.status === 'active') return 'active';
	if (item.status === 'planned') return 'planned';
	return item.finalValue! >= item.goal.targetValue ? 'met' : 'missed';
}

const states = {
	met: { label: 'Splněno', color: 'bg-positive/10 text-positive', icon: Check },
	missed: {
		label: 'Nesplněno',
		color: 'bg-negative/10 text-negative',
		icon: X,
	},
	active: {
		label: 'Aktivní',
		color: 'bg-primary/10 text-primary',
		icon: Target,
	},
	planned: {
		label: 'Plánováno',
		color: 'bg-muted text-muted-foreground',
		icon: Clock,
	},
};

function Calendar({
	data,
	selected,
	onSelect,
}: {
	data: GoalOverview;
	selected: MonthSelection | null;
	onSelect: (month: MonthSelection | null) => void;
}) {
	const byId = new Map(data.items.map((item) => [item.goal.id, item]));
	return (
		<Panel
			title="Měsíční cíle"
			description="Výběrem měsíce zobrazíte jeho cíle a průběh plnění."
		>
			<div className="space-y-4">
				{data.monthly.map(
					({ name, months: groups, results, longestStreak }) => (
						<section key={name}>
							<div className="mb-2 flex flex-wrap items-baseline justify-between gap-2">
								<h3 className="text-sm font-semibold">{name}</h3>
								<p className="text-xs text-muted-foreground">
									Splněno {results.successful} / {results.closed} · Nejdelší
									série {longestStreak} z 12
								</p>
							</div>
							<div className="grid grid-cols-12 gap-1.5">
								{groups.map((ids, index) => {
									if (!ids.length)
										return (
											<span
												key={index}
												className="flex flex-col items-center justify-center gap-1 rounded-lg border border-dashed py-2 text-xs text-muted-foreground"
											>
												{months[index]}
												<span>–</span>
											</span>
										);
									const statuses = ids.map((id) => status(byId.get(id)!));
									const state =
										states[
											statuses.includes('missed')
												? 'missed'
												: statuses.includes('active')
													? 'active'
													: statuses.includes('planned')
														? 'planned'
														: 'met'
										];
									const active =
										selected?.name === name && selected.index === index;
									return (
										<button
											key={index}
											type="button"
											className={cn(
												'flex flex-col items-center justify-center gap-1 rounded-lg py-2 text-xs font-medium hover:ring-1 hover:ring-current aria-pressed:ring-2 aria-pressed:ring-primary',
												state.color,
											)}
											aria-pressed={active}
											aria-label={
												name + ' · ' + months[index] + ' · ' + state.label
											}
											title={state.label + ' · ' + ids.length}
											onClick={() => onSelect(active ? null : { name, index })}
										>
											{months[index]}
											<state.icon className="size-4" aria-hidden="true" />
										</button>
									);
								})}
							</div>
						</section>
					),
				)}
				<div className="flex flex-wrap gap-4 text-xs text-muted-foreground">
					{Object.values(states).map(({ icon: Icon, label, color }) => (
						<span key={label} className="flex items-center gap-1.5">
							<Icon
								aria-hidden="true"
								className={cn('size-5 rounded p-0.5', color)}
							/>
							{label}
						</span>
					))}
				</div>
			</div>
		</Panel>
	);
}

function GoalRow({
	item,
	active,
	onClick,
}: {
	item: GoalProgress;
	active: boolean;
	onClick: () => void;
}) {
	const { goal } = item;
	const state = states[status(item)];
	return (
		<button
			type="button"
			aria-pressed={active}
			onClick={onClick}
			className="space-y-2 rounded-xl border p-3 text-left tabular-nums hover:bg-muted/70 focus-visible:outline-offset-[-3px] aria-pressed:border-primary/50 aria-pressed:bg-primary/5"
		>
			<span className="flex items-center justify-between gap-2 text-sm font-semibold">
				{labels[goal.type]}
				<span className={cn('rounded-md px-2 py-1 text-xs', state.color)}>
					{state.label}
				</span>
			</span>
			<span className="flex flex-wrap items-center justify-between gap-1 text-xs text-muted-foreground">
				<span>
					{date(goal.startDate)} – {date(goal.endDate)}
				</span>
				<strong className="text-foreground">
					{item.status === 'planned'
						? money(goal.targetValue, goal.currency)
						: percent(goal.completionPercent, false, 1)}
				</strong>
			</span>
			{item.status !== 'planned' && (
				<span className="block h-1.5 overflow-hidden rounded-full bg-muted">
					<span
						className={cn(
							'block h-full rounded-full',
							status(item) === 'met'
								? 'bg-positive'
								: status(item) === 'missed'
									? 'bg-negative'
									: 'bg-chart-1',
						)}
						style={{
							width: Math.max(0, Math.min(goal.completionPercent, 100)) + '%',
						}}
					/>
				</span>
			)}
		</button>
	);
}

function GoalDetail({ item }: { item: GoalProgress }) {
	const { goal, finalValue } = item;
	const amount = (value: number) => money(value, goal.currency);
	const planned = item.status === 'planned';
	const remaining =
		finalValue === null ? goal.remainingAmount : goal.targetValue - finalValue;
	const state = states[status(item)];
	return (
		<Panel
			title={labels[goal.type]}
			caption={
				<span className={cn('rounded-md px-2 py-1 font-medium', state.color)}>
					{state.label}
				</span>
			}
			description={
				date(goal.startDate) +
				' – ' +
				date(goal.endDate) +
				(goal.repeatable === 'weekly'
					? ' · Týdenní cíl'
					: goal.repeatable === 'monthly'
						? ' · Měsíční cíl'
						: '')
			}
		>
			<Figures
				items={[
					['Na začátku', planned ? '—' : amount(goal.valueAtStart)],
					[
						finalValue === null ? 'Aktuálně' : 'Výsledek',
						planned ? '—' : amount(finalValue ?? goal.currentValue),
					],
					['Cíl', amount(goal.targetValue)],
					[
						remaining < 0
							? 'Nad cílem'
							: finalValue !== null
								? 'Chybělo'
								: 'Zbývá',
						planned ? '—' : amount(Math.abs(remaining)),
					],
				]}
			/>
			<div className="mt-4">
				{planned ? (
					<Empty>Plnění se začne sledovat po aktivaci cíle.</Empty>
				) : (
					<BalanceChart
						points={item.history.map(({ date, value }) => ({
							date,
							currentValue: value,
							investedAmount: goal.targetValue,
						}))}
						currency={goal.currency}
						label="Hodnota"
						reference="Cíl"
						description={'Vývoj plnění · ' + labels[goal.type]}
					/>
				)}
			</div>
			<p className="mt-3 text-xs text-muted-foreground">
				Aktualizováno {dateTime(goal.updatedAt)}
			</p>
		</Panel>
	);
}
