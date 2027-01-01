import { useState } from 'react';
import {
	Banknote,
	BriefcaseBusiness,
	ChartColumnIncreasing,
	ChevronDown,
	CircleCheck,
	Coins,
	CreditCard,
	History,
	Presentation,
} from 'lucide-react';
import { Link } from 'react-router';
import { Button } from '@/components/ui/button';
import { useSession } from '@/lib/session';
import { cn } from '@/lib/utils';
import type { PortfolioGoal } from '../../../../shared/dashboard';
import { date, dateTime } from './format';
import {
	cardValue,
	completedCount,
	groupGoals,
	type GoalGroup,
} from './goal-groups';
import { labels, repetition } from './goal-period';
import { DataIssue, Empty, Panel } from './section';
import type { DashboardSection } from './use-dashboard';

const income = {
	label: 'Příjem z práce',
	icon: ChartColumnIncreasing,
	color: 'bg-indigo-500/10 text-indigo-700 dark:text-indigo-300',
};
const dividends = {
	label: 'Čisté dividendy',
	icon: Banknote,
	color: 'bg-positive/10 text-positive',
};

const appearance = {
	annual_performance: {
		label: 'Výkonnost portfolia (TWR)',
		icon: Presentation,
		color: 'bg-primary/10 text-primary',
	},
	portfolio_value: {
		label: 'Hodnota portfolia',
		icon: BriefcaseBusiness,
		color: 'bg-chart-2/10 text-violet-700 dark:text-violet-300',
	},
	total_invested_amount: {
		label: 'Investovaná částka',
		icon: Coins,
		color: 'bg-cyan-500/10 text-cyan-700 dark:text-cyan-300',
	},
	total_dividend_amount: dividends,
	average_monthly_dividend: {
		...dividends,
		label: 'Průměrné měsíční dividendy',
	},
	total_income: income,
	monthly_income: income,
	own_contributions: {
		label: 'Vlastní vklady (odhad)',
		icon: CreditCard,
		color: 'bg-teal-500/10 text-teal-700 dark:text-teal-300',
	},
};

function Segments({
	count,
	percent,
	color,
	track,
}: {
	count: number;
	percent: number;
	color: string;
	track: string;
}) {
	return Array.from({ length: count }, (_, index) => (
		<span key={index} className={cn('flex-1 rounded-[3px]', track)}>
			<span
				className={cn('block h-full rounded-[3px]', color)}
				style={{
					width:
						Math.min(100, Math.max(0, percent * count - 100 * index)) + '%',
				}}
			/>
		</span>
	));
}

function GoalCard({
	goal,
	group,
	detail,
}: {
	goal: PortfolioGoal;
	group: GoalGroup;
	detail: boolean;
}) {
	const { state } = useSession();
	const { icon: Icon, label, color } = appearance[goal.type];
	const title = goal.name ?? label;
	const progress = Math.min(100, Math.max(0, goal.completionPercent));
	const done = progress >= 100;
	const amount = (value: number, difference = false) =>
		cardValue(goal, value, difference);
	const current = amount(goal.currentValue);
	const start = amount(goal.valueAtStart);
	const target = amount(goal.targetValue);
	const change = goal.currentValue - goal.valueAtStart;
	return (
		<article className="@container flex min-w-0 flex-col rounded-xl border bg-card px-4 py-3.5">
			<div className="flex min-h-8 items-center gap-2">
				<span
					className={cn(
						'grid size-8 shrink-0 place-items-center rounded-lg',
						color,
					)}
				>
					<Icon className="size-[18px]" aria-hidden="true" />
				</span>
				<h4 className="text-sm leading-4 font-semibold tracking-tight wrap-anywhere @min-[335px]:text-[15px]">
					{title}
				</h4>
				{done && (
					<span className="ml-auto flex shrink-0 items-center gap-1 text-xs font-semibold text-positive">
						<CircleCheck className="size-4" aria-hidden="true" />
						<span className="sr-only @min-[335px]:not-sr-only">Splněno</span>
					</span>
				)}
			</div>
			<dl className="mt-3 grid grid-cols-2 items-baseline gap-x-1 gap-y-0.5 text-xs text-muted-foreground">
				<div className="contents">
					<dt>Aktuálně</dt>
					<dd
						className={cn(
							'row-start-2 text-lg leading-tight font-bold tracking-tight wrap-anywhere @min-[284px]:text-xl @min-[335px]:text-[22px]',
							goal.currentValue < 0
								? 'text-negative'
								: done
									? 'text-positive'
									: 'text-primary',
						)}
					>
						{current}
					</dd>
				</div>
				<div className={cn('contents text-right', done && 'text-positive')}>
					<dt>{goal.remainingAmount < 0 ? 'Nad cílem' : 'Zbývá'}</dt>
					<dd
						className={cn(
							'row-start-2 text-base leading-tight font-semibold tracking-tight wrap-anywhere @min-[335px]:text-lg',
							!done && 'text-foreground',
						)}
					>
						{amount(Math.abs(goal.remainingAmount), true)}
					</dd>
				</div>
			</dl>
			<div
				role="progressbar"
				aria-label={title + ' · ' + group.periodLabel}
				aria-valuenow={progress}
				aria-valuetext={
					'Aktuálně ' + current + ', start ' + start + ', cíl ' + target
				}
				className="relative mt-3.5 flex h-2.5 gap-1"
			>
				<Segments
					count={4}
					percent={progress}
					track="bg-muted"
					color={done ? 'bg-positive' : 'bg-chart-1'}
				/>
				{group.time && (
					<span
						aria-hidden="true"
						className="absolute -top-1 h-[18px] w-[3px] -translate-x-1/2 rounded bg-foreground ring-[1.5px] ring-card"
						style={{ left: group.time.elapsedPercent + '%' }}
					/>
				)}
			</div>
			<dl className="mt-2.5 grid grid-cols-2 gap-1 text-xs text-muted-foreground">
				<div className="flex flex-col @min-[284px]:flex-row @min-[284px]:flex-wrap @min-[284px]:gap-x-1">
					<dt>Start</dt>
					<dd className="font-medium text-foreground">{start}</dd>
				</div>
				<div className="flex flex-col justify-end text-right @min-[284px]:flex-row @min-[284px]:flex-wrap @min-[284px]:gap-x-1">
					<dt>Cíl</dt>
					<dd className="font-medium text-foreground">{target}</dd>
				</div>
			</dl>
			{detail && (
				<div className="mt-3 flex min-h-[7.375rem] flex-1 flex-col gap-1.5 border-t pt-3 text-xs text-muted-foreground">
					{goal.name && goal.name !== labels[goal.type] && (
						<p className="font-semibold">{labels[goal.type]}</p>
					)}
					<div className="flex flex-wrap justify-between gap-1">
						<span>
							{date(goal.startDate)} – {date(goal.endDate)}
							{goal.repeatable && ' · ' + repetition[goal.repeatable]}
						</span>
						{group.time && <span>Zbývá {group.time.remaining}</span>}
					</div>
					<p className="flex flex-wrap justify-between gap-1">
						Změna od začátku
						<strong
							className={change < 0 ? 'text-negative' : 'text-foreground'}
						>
							{change > 0 ? '+' : ''}
							{amount(change, true)}
						</strong>
					</p>
					{goal.pace && (
						<p className="flex flex-wrap justify-between gap-1">
							Plán k dnešku <strong>{amount(goal.pace.plannedValue)}</strong>
						</p>
					)}
					{goal.pace?.projectedValue != null && (
						<p className="flex flex-wrap justify-between gap-1">
							Odhad za rok <strong>{amount(goal.pace.projectedValue)}</strong>
						</p>
					)}
					<div className="mt-auto flex flex-wrap justify-between gap-1">
						<span>Aktualizováno {dateTime(goal.updatedAt)}</span>
						<Link
							className="font-semibold text-primary hover:underline"
							to={
								'/goals?year=' +
								goal.endDate.slice(0, 4) +
								'&goal=' +
								encodeURIComponent(goal.id)
							}
							state={state?.revision}
						>
							Vývoj cíle
						</Link>
					</div>
				</div>
			)}
		</article>
	);
}

function GoalSection({ group, detail }: { group: GoalGroup; detail: boolean }) {
	const { time, goals } = group;
	// Add a time summary only when a free column remains in the last row.
	const two = goals.length % 2 !== 0;
	const three = goals.length % 3 !== 0;
	const days = time && time.elapsedDays + ' z ' + time.days + ' dní';
	return (
		<section aria-labelledby={'goals-' + group.key}>
			<div className="mb-2.5 flex items-center gap-3">
				<h3 id={'goals-' + group.key} className="text-base font-semibold">
					{group.title}
				</h3>
				<span className="text-sm font-medium text-muted-foreground">
					{group.periodLabel}
				</span>
				<div className="h-px flex-1 bg-border" />
				{time && (
					<span
						className={cn(
							'text-xs text-muted-foreground',
							two && '@min-[640px]:@max-[880px]:hidden',
							three && '@min-[880px]:hidden',
						)}
					>
						{time.elapsedDays === 1 ? 'Uplynul' : 'Uplynulo'} {days}
					</span>
				)}
			</div>
			<div className="grid auto-rows-fr grid-cols-1 gap-3 @min-[640px]:grid-cols-2 @min-[880px]:grid-cols-3">
				{goals.map((goal) => (
					<GoalCard key={goal.id} goal={goal} group={group} detail={detail} />
				))}
				{time && (two || three) && (
					<aside
						className={cn(
							'hidden flex-col justify-center gap-4 rounded-xl border bg-muted/65 p-4 text-muted-foreground',
							two && '@min-[640px]:@max-[880px]:flex',
							three && '@min-[880px]:flex',
						)}
					>
						<div className="flex items-baseline justify-between gap-2">
							<h4 className="text-sm font-semibold text-foreground">
								Uplynulý čas
							</h4>
							<span className="text-xs font-semibold">{days}</span>
						</div>
						<div className="flex h-6 gap-0.5" aria-hidden="true">
							<Segments
								count={time.ticks}
								percent={time.elapsedPercent}
								track="bg-border"
								color="bg-muted-foreground"
							/>
						</div>
						<dl className="flex justify-between gap-2 text-xs">
							<div>
								<dt>{group.remaining}</dt>
								<dd className="mt-1 text-lg font-semibold text-foreground">
									{time.remaining}
								</dd>
							</div>
							<div className="text-right">
								<dt>Splněné cíle</dt>
								<dd className="mt-1 text-lg font-semibold text-foreground">
									{completedCount(goals)}
								</dd>
							</div>
						</dl>
					</aside>
				)}
			</div>
		</section>
	);
}

export default function PortfolioGoals({
	section,
	today,
}: {
	section: DashboardSection<PortfolioGoal[]>;
	today?: string;
}) {
	const [detail, setDetail] = useState(false);
	const goals = section.data ?? [];
	const groups = groupGoals(goals, today);
	return (
		<Panel
			title="Aktuální cíle portfolia"
			className="gap-3 xl:py-4"
			caption={goals.length > 0 && 'Splněno ' + completedCount(goals)}
			actions={
				<>
					{goals.length > 0 && (
						<Button
							variant="ghost"
							size="sm"
							className="text-primary"
							aria-expanded={detail}
							aria-controls="portfolio-goals"
							onClick={() => setDetail(!detail)}
						>
							{detail ? 'Skrýt detail' : 'Detail cílů'}
							<ChevronDown
								className={detail ? 'rotate-180' : ''}
								aria-hidden="true"
							/>
						</Button>
					)}
					<Button asChild size="sm" variant="outline">
						<Link to="/goals">
							<History aria-hidden="true" />
							Historie cílů
						</Link>
					</Button>
				</>
			}
			notice={
				section.issue && (
					<DataIssue issue={section.issue} stale={section.data !== null} />
				)
			}
		>
			{section.data?.length === 0 && (
				<Empty>Zatím nemáte žádné aktivní cíle portfolia.</Empty>
			)}
			{goals.length > 0 && (
				<div id="portfolio-goals" className="@container space-y-5 tabular-nums">
					<div className="flex gap-4 text-xs text-muted-foreground">
						<span className="flex items-center gap-1.5">
							<span className="h-2 w-5 rounded-xs bg-chart-1" />
							Postup k cíli
						</span>
						{groups.some((group) => group.time) && (
							<span className="flex items-center gap-1.5">
								<span className="h-4 w-[3px] rounded bg-foreground" />
								Uplynulý čas
							</span>
						)}
					</div>
					{groups.map((group) => (
						<GoalSection key={group.key} group={group} detail={detail} />
					))}
					{detail && goals.some((goal) => goal.unit === 'percent') && (
						<p className="rounded-lg bg-muted/65 p-3 text-xs leading-relaxed text-muted-foreground">
							<strong className="text-foreground">Jak číst TWR?</strong>{' '}
							Aktuální výnos je v procentech, rozdíl do cíle v procentních
							bodech. Každý dílek je čtvrtina cesty od startu k cíli. Při
							poklesu pod start zůstává pruh prázdný.
						</p>
					)}
				</div>
			)}
		</Panel>
	);
}
