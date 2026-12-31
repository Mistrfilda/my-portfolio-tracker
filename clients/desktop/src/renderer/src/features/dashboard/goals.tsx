import { useState } from 'react';
import { ChevronDown, CircleCheck, History } from 'lucide-react';
import { useSession } from '@/lib/session';
import { Link } from 'react-router';
import type { PortfolioGoal } from '../../../../shared/dashboard';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { date, dateTime, percent } from './format';
import { goalPeriod, goalValue, labels, repetition } from './goal-period';
import { DataIssue, Empty, Panel } from './section';
import type { DashboardSection } from './use-dashboard';

const relative = new Intl.RelativeTimeFormat('cs-CZ', { numeric: 'auto' });

function GoalCard({
	goal,
	detail,
	today,
}: {
	goal: PortfolioGoal;
	detail: boolean;
	today?: string;
}) {
	const { state } = useSession();
	const label = goal.name ?? labels[goal.type];
	const completion = percent(goal.completionPercent, false);
	const progress = Math.min(100, Math.max(0, goal.completionPercent));
	const done = goal.completionPercent >= 100;
	const amount = (value: number) => goalValue(goal, value);
	return (
		<article className="min-w-0 space-y-2 rounded-xl bg-muted/55 px-3.5 py-3 tabular-nums">
			<div className="flex items-center justify-between gap-2">
				<h4 className="wrap-anywhere text-sm font-semibold">{label}</h4>
				<strong
					className={cn(
						'flex shrink-0 items-center gap-1 text-sm',
						done ? 'text-positive' : 'text-primary',
					)}
				>
					{done && <CircleCheck className="size-3.5" aria-hidden="true" />}
					{completion}
				</strong>
			</div>
			<div
				role="progressbar"
				aria-label={
					label + ' · ' + date(goal.startDate) + ' – ' + date(goal.endDate)
				}
				aria-valuemin={0}
				aria-valuemax={100}
				aria-valuenow={progress}
				aria-valuetext={completion}
				className="h-1.5 overflow-hidden rounded-full bg-border"
			>
				<div
					className={cn(
						'h-full rounded-full',
						done ? 'bg-positive' : 'bg-chart-1',
					)}
					style={{ width: progress + '%' }}
				/>
			</div>
			<div className="flex flex-wrap items-baseline justify-between gap-x-2 gap-y-1">
				<strong className="text-sm font-semibold">
					{amount(goal.currentValue)}
				</strong>
				<span
					className={cn(
						'text-xs',
						done ? 'text-positive' : 'text-muted-foreground',
					)}
				>
					{goal.remainingAmount === 0
						? 'Cíl splněn'
						: (goal.remainingAmount < 0 ? 'Nad cílem ' : 'Zbývá ') +
							goalValue(goal, Math.abs(goal.remainingAmount), true)}
				</span>
			</div>
			{detail && (
				<div className="space-y-2 border-t pt-2 text-xs text-muted-foreground">
					<p>
						{date(goal.startDate)} – {date(goal.endDate)}
						{goal.repeatable && ' · ' + repetition[goal.repeatable]}
					</p>
					{goal.name && <p>{labels[goal.type]}</p>}
					{today && (
						<p>
							Konec období{' '}
							{relative.format(
								(Date.parse(goal.endDate) - Date.parse(today)) / 86_400_000,
								'day',
							)}
						</p>
					)}
					<dl className="flex flex-wrap justify-between gap-2">
						<div>
							<dt>Start</dt>
							<dd className="mt-1 font-semibold text-foreground">
								{amount(goal.valueAtStart)}
							</dd>
						</div>
						<div>
							<dt>Cíl</dt>
							<dd className="mt-1 font-semibold text-foreground">
								{amount(goal.targetValue)}
							</dd>
						</div>
					</dl>
					{goal.pace && (
						<p>
							Plán k dnešku {amount(goal.pace.plannedValue)} · uplynulo{' '}
							{percent(goal.pace.elapsedPercent, false, 1)} období
						</p>
					)}
					{goal.pace?.projectedValue != null && (
						<p>Odhad za rok {amount(goal.pace.projectedValue)}</p>
					)}
					<div className="flex flex-wrap justify-between gap-2">
						<span>Aktualizováno {dateTime(goal.updatedAt)}</span>
						<Link
							className="font-medium text-primary hover:underline"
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

export function PortfolioGoals({
	section,
	today,
}: {
	section: DashboardSection<PortfolioGoal[]>;
	today?: string;
}) {
	const [detail, setDetail] = useState(false);
	const groups = [
		{ key: 'yearly', title: 'Roční cíle' },
		{ key: 'monthly', title: 'Měsíční cíle' },
		{ key: 'other', title: 'Další cíle portfolia' },
	] as const;
	const goals = section.data ?? [];
	const completed = goals.filter(
		(goal) => goal.completionPercent >= 100,
	).length;
	return (
		<Panel
			title="Aktuální cíle portfolia"
			className="gap-3 xl:py-4"
			caption={
				goals.length > 0 && 'Splněno ' + completed + ' / ' + goals.length
			}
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
				<div id="portfolio-goals" className="flex flex-wrap gap-3">
					{groups.map((group) => {
						const members = goals.filter(
							(goal) => goalPeriod(goal) === group.key,
						);
						if (!members.length) return null;
						return (
							<section
								key={group.key}
								aria-labelledby={'goals-' + group.key}
								className="min-w-0 basis-0"
								style={{
									flexGrow: members.length,
									minWidth: 'min(100%, 16rem)',
								}}
							>
								<h3
									id={'goals-' + group.key}
									className="mb-2 text-xs font-medium text-muted-foreground"
								>
									{group.title}
								</h3>
								<div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,16rem),1fr))] gap-3">
									{members.map((goal) => (
										<GoalCard
											key={goal.id}
											goal={goal}
											detail={detail}
											today={today}
										/>
									))}
								</div>
							</section>
						);
					})}
				</div>
			)}
		</Panel>
	);
}
