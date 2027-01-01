import { Link, useLocation } from 'react-router';
import { useSession } from '@/lib/session';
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
import type { PortfolioGoal } from '../../../../shared/dashboard';
import { GoalDialog } from './goal-dialog';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { date, dateTime, months, percent } from '../dashboard/format';
import {
	goalPeriod,
	goalValue,
	labels,
	repetition,
} from '../dashboard/goal-period';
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
	const location = useLocation();
	return <GoalReport key={location.key} />;
}

function GoalReport() {
	const [editing, setEditing] = useState<PortfolioGoal | 'new' | null>(null);
	const [choice, setChoice] = useState<{
		year: number;
		years: number[];
	} | null>(null);
	const { state } = useSession();
	const location = useLocation();
	const params = new URLSearchParams(
		location.state === state?.revision ? location.search : '',
	);
	const linkedYear = Number(params.get('year'));
	const year =
		choice?.year ??
		(Number.isInteger(linkedYear) && linkedYear >= 1900 && linkedYear <= 9999
			? linkedYear
			: null);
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
						<Button onClick={() => setEditing('new')}>Vytvořit cíl</Button>
					</>
				)
			}
		>
			{data &&
				(data.items.length ? (
					<Overview
						onEdit={setEditing}
						key={data.year}
						data={data}
						linkedId={choice ? '' : (params.get('goal') ?? '')}
					/>
				) : (
					<Empty>Pro rok {data.year} zatím nemáte žádné cíle.</Empty>
				))}
			{editing && (
				<GoalDialog
					{...(editing === 'new' ? {} : { goal: editing })}
					refresh={report.refresh}
					onClose={() => setEditing(null)}
				/>
			)}
		</ReportLayout>
	);
}

function Overview({
	onEdit,
	data,
	linkedId,
}: {
	onEdit: (goal: PortfolioGoal) => void;
	data: GoalOverview;
	linkedId: string;
}) {
	const { results, annualResults, items } = data;
	const [filter, setFilter] = useState<Filter>('all');
	const [month, setMonth] = useState<MonthSelection | null>(null);
	const [selected, setSelected] = useState(linkedId);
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
				{current && (
					<GoalDetail item={current} onEdit={() => onEdit(current.goal)} />
				)}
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

const valueLabels = {
	active: 'Aktuálně',
	closed: 'Výsledek',
	planned: 'Cíl',
};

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
	const result = status(item);
	const state = states[result];
	const value =
		item.status === 'planned'
			? goal.targetValue
			: (item.finalValue ?? goal.currentValue);
	return (
		<button
			type="button"
			aria-pressed={active}
			onClick={onClick}
			className="space-y-2 rounded-xl border p-3 text-left tabular-nums hover:bg-muted/70 focus-visible:outline-offset-[-3px] aria-pressed:border-primary/50 aria-pressed:bg-primary/5"
		>
			<span className="flex items-center justify-between gap-2 text-sm font-semibold">
				<span className="wrap-anywhere">{goal.name ?? labels[goal.type]}</span>
				<span className={cn('rounded-md px-2 py-1 text-xs', state.color)}>
					{state.label}
				</span>
			</span>
			<span className="flex flex-wrap items-baseline justify-between gap-x-2 gap-y-1 text-xs text-muted-foreground">
				<span>
					{date(goal.startDate)} – {date(goal.endDate)}
				</span>
				<span className="ml-auto flex items-baseline gap-1.5">
					{valueLabels[item.status]}
					<strong
						className={cn(
							'text-foreground',
							result === 'active' && 'text-primary',
							(result === 'missed' || (result === 'active' && value < 0)) &&
								'text-negative',
							result !== 'planned' &&
								value >= goal.targetValue &&
								'text-positive',
						)}
					>
						{goalValue(goal, value)}
					</strong>
				</span>
			</span>
			{item.status !== 'planned' && (
				<span className="block h-1.5 overflow-hidden rounded-full bg-muted">
					<span
						className={cn(
							'block h-full rounded-full',
							result === 'met'
								? 'bg-positive'
								: result === 'missed'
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

function GoalDetail({
	item,
	onEdit,
}: {
	item: GoalProgress;
	onEdit: () => void;
}) {
	const session = useSession();
	const { goal, finalValue } = item;
	const amount = (value: number) => goalValue(goal, value);
	const { pace } = goal;
	const gap = pace ? goal.currentValue - pace.plannedValue : 0;
	const estimate =
		pace?.projectedValue == null
			? null
			: pace.projectedValue - goal.targetValue;
	const plan = item.history.map((point) => point.plannedValue);
	const planned = item.status === 'planned';
	const remaining =
		finalValue === null ? goal.remainingAmount : goal.targetValue - finalValue;
	const state = states[status(item)];
	return (
		<Panel
			title={goal.name ?? labels[goal.type]}
			actions={
				<>
					{goal.hasScenario && (
						<Link
							className="text-sm font-medium text-primary hover:underline"
							to={'/finance/independence?goalId=' + goal.id}
							state={session.state?.revision}
						>
							Otevřít scénář
						</Link>
					)}
					<Button variant="outline" size="sm" onClick={onEdit}>
						Upravit cíl
					</Button>
				</>
			}
			caption={
				<span className={cn('rounded-md px-2 py-1 font-medium', state.color)}>
					{state.label}
				</span>
			}
			description={
				date(goal.startDate) +
				' – ' +
				date(goal.endDate) +
				(goal.repeatable ? ' · ' + repetition[goal.repeatable] : '') +
				(goal.name ? ' · ' + labels[goal.type] : '')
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
						planned ? '—' : goalValue(goal, Math.abs(remaining), true),
					],
				]}
			/>
			{!planned && (
				<ol
					aria-label="Milníky plnění"
					className="mt-4 grid grid-cols-4 gap-1.5 text-center text-xs tabular-nums"
				>
					{[25, 50, 75, 100].map((step) => (
						<li
							key={step}
							className={cn(
								'rounded-md border-t-4 py-1.5 font-semibold',
								goal.completionPercent >= step
									? 'border-positive bg-positive/10 text-positive'
									: 'border-border text-muted-foreground',
							)}
						>
							<span className="sr-only">
								{goal.completionPercent >= step ? 'Splněno' : 'Zbývá'}
							</span>
							{step} %
						</li>
					))}
				</ol>
			)}
			{pace && (
				<div className="mt-4 space-y-1.5 rounded-lg bg-muted/50 p-3 text-sm tabular-nums">
					<div className="flex flex-wrap justify-between gap-2">
						<strong>Plán k dnešku {amount(pace.plannedValue)}</strong>
						<span className="text-muted-foreground">
							Uplynulo {percent(pace.elapsedPercent, false, 1)} období
						</span>
					</div>
					<p className={gap >= 0 ? 'text-positive' : 'text-negative'}>
						{Math.abs(gap) < 0.005
							? 'Podle plánu'
							: goalValue(goal, Math.abs(gap), true) +
								(gap > 0 ? ' před plánem' : ' za plánem')}
					</p>
					{pace.requiredMonthly !== null && (
						<p>
							Potřeba měsíčně včetně tohoto měsíce ·{' '}
							{amount(pace.requiredMonthly)}
						</p>
					)}
					{pace.projectedValue !== null && estimate !== null && (
						<>
							<p>
								Očekávané zbývající dividendy ·{' '}
								{amount(pace.projectedValue - goal.currentValue)}
							</p>
							<p>
								Odhad za rok · <strong>{amount(pace.projectedValue)}</strong> ·{' '}
								{Math.abs(estimate) < 0.005
									? 'Přesně na cíli'
									: amount(Math.abs(estimate)) +
										(estimate < 0 ? ' pod cílem' : ' nad cílem')}
							</p>
						</>
					)}
				</div>
			)}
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
						percentage={goal.unit === 'percent'}
						plan={plan.every((v) => v !== undefined) ? plan : undefined}
						label="Hodnota"
						reference="Cíl"
						description={'Vývoj plnění · ' + (goal.name ?? labels[goal.type])}
					/>
				)}
			</div>
			<p className="mt-3 text-xs text-muted-foreground">
				Aktualizováno {dateTime(goal.updatedAt)}
			</p>
		</Panel>
	);
}
