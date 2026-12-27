import { useCallback, useState } from 'react';
import { BriefcaseBusiness, CalendarDays, Clock, Target } from 'lucide-react';
import type {
	IncomeMonth,
	WorkIncomeOverview,
} from '../../../../shared/finance';
import { cn } from '@/lib/utils';
import { dateTime, money, percent } from '../dashboard/format';
import { Empty, Panel } from '../dashboard/section';
import { Metric } from '../dashboard/totals';
import { ReportLayout } from '../reports/report-layout';
import { useResource } from '../reports/use-report';
import { hours, monthNames } from './format';
import { YearPicker } from './period';

export default function WorkIncome() {
	const [year, setYear] = useState(() => new Date().getFullYear());
	const report = useResource(
		useCallback(() => window.desktop!.reports.workIncome(year), [year]),
	);
	const data = report.view?.data;
	return (
		<ReportLayout
			title="Příjmy z práce"
			{...report}
			controls={<YearPicker year={year} onChange={setYear} />}
		>
			{data &&
				(data.items.length ? (
					<Income data={data} />
				) : (
					<Empty>Za rok {year} zatím nemáte evidované příjmy z práce.</Empty>
				))}
		</ReportLayout>
	);
}

function Income({ data }: { data: WorkIncomeOverview }) {
	const current = data.items.find((item) => item.month === data.currentMonth);
	const peak = Math.max(1, ...data.items.map((item) => item.amount));
	return (
		<>
			<div className="grid grid-cols-3 gap-3">
				<Metric
					featured
					label="Příjem za rok"
					icon={BriefcaseBusiness}
					value={money(data.total)}
					caption={'Evidované měsíce · ' + data.items.length}
				/>
				<Metric
					label="Odpracováno"
					icon={Clock}
					iconColor="bg-chart-2/10 text-chart-2"
					value={hours(data.hours)}
					caption={
						data.hours > 0
							? money(data.total / data.hours) + ' za hodinu'
							: 'Bez odpracovaných hodin'
					}
				/>
				<Metric
					label="Měsíční průměr"
					icon={CalendarDays}
					iconColor="bg-positive/10 text-positive"
					value={money(data.total / data.items.length)}
					caption="Za evidované měsíce"
				/>
			</div>
			<div
				className={cn(
					'grid items-start gap-4',
					data.currentMonth &&
						'min-[1150px]:grid-cols-[minmax(0,1.8fr)_minmax(0,1fr)]',
				)}
			>
				<Panel title="Příjmy po měsících" caption={data.year}>
					<table className="w-full text-right text-sm tabular-nums">
						<thead className="text-xs text-muted-foreground">
							<tr>
								<th className="pb-3 text-left">Měsíc</th>
								<th className="pb-3">Hodiny</th>
								<th className="pb-3">Kč/h</th>
								<th className="pb-3">Příjem</th>
							</tr>
						</thead>
						<tbody className="divide-y">
							{data.items.map((item) => (
								<tr
									key={item.month}
									className={cn(item === current && 'text-primary')}
								>
									<th scope="row" className="py-3 text-left font-medium">
										<div className="flex items-center gap-3">
											<span className="w-24">{monthNames[item.month - 1]}</span>
											<span className="h-2 flex-1 overflow-hidden rounded-full bg-muted">
												<span
													className="block h-full rounded-full bg-chart-1"
													style={{
														width:
															Math.max(0, (item.amount / peak) * 100) + '%',
													}}
												/>
											</span>
										</div>
									</th>
									<td className="pl-4">{hours(item.hours)}</td>
									<td className="pl-4">
										{item.hourlyRate.toLocaleString('cs-CZ')}
									</td>
									<td className="pl-4 font-semibold">
										{money(item.amount, 'CZK', 2)}
									</td>
								</tr>
							))}
						</tbody>
					</table>
				</Panel>
				{data.currentMonth && (
					<Panel
						title={monthNames[data.currentMonth - 1] + ' ' + data.year}
						caption="Aktuální měsíc"
						description={
							current
								? 'Aktualizováno ' + dateTime(current.updatedAt)
								: undefined
						}
					>
						{current ? (
							<Planner
								key={current.month}
								month={current}
								goal={data.goal}
								days={data.workingDaysLeft}
							/>
						) : (
							<Empty>Za aktuální měsíc zatím není evidovaný příjem.</Empty>
						)}
					</Panel>
				)}
			</div>
		</>
	);
}

function Planner({
	month,
	goal,
	days,
}: {
	month: IncomeMonth;
	goal: number | null;
	days: number | null;
}) {
	const [custom, setCustom] = useState('');
	const target = custom === '' ? goal : Number(custom);
	const difference =
		target && target > 0 ? Math.max(0, target - month.amount) : null;
	const remaining =
		difference !== null && month.hourlyRate > 0
			? difference / month.hourlyRate
			: null;
	return (
		<div className="space-y-4 text-sm tabular-nums">
			<div className="rounded-xl bg-accent px-4 py-3 text-accent-foreground">
				<p className="text-2xl font-semibold">{money(month.amount)}</p>
				<p className="mt-1 text-xs">
					{hours(month.hours)} · {money(month.hourlyRate)}/h
				</p>
			</div>
			{goal !== null && goal > 0 && (
				<div>
					<div className="flex items-center gap-2 font-semibold">
						<Target className="size-4 text-primary" aria-hidden="true" />
						Měsíční cíl <span className="ml-auto">{money(goal)}</span>
					</div>
					<div className="my-2 h-2 overflow-hidden rounded-full bg-muted">
						<div
							className="h-full rounded-full bg-positive"
							style={{
								width:
									Math.min(100, Math.max(0, (month.amount / goal) * 100)) + '%',
							}}
						/>
					</div>
					<p className="text-xs text-muted-foreground">
						Splněno {percent((month.amount / goal) * 100, false, 1)}
					</p>
				</div>
			)}
			<div className="space-y-3 border-t pt-4">
				<label className="block text-xs font-medium">
					Zkusit cílový příjem v Kč
					<input
						type="number"
						min="1"
						className="mt-2 h-9 w-full rounded-lg border px-3 text-sm"
						placeholder={goal && goal > 0 ? String(goal) : 'Zadejte částku'}
						value={custom}
						onChange={(e) => setCustom(e.target.value)}
					/>
				</label>
				{difference !== null &&
					(difference === 0 ? (
						<p className="font-medium text-positive">Cíl je splněn.</p>
					) : (
						<dl className="space-y-2">
							<div className="flex justify-between">
								<dt>Do cíle zbývá</dt>
								<dd className="font-semibold">{money(difference)}</dd>
							</div>
							{remaining !== null && (
								<div className="flex justify-between">
									<dt>Potřebný čas</dt>
									<dd className="font-semibold">{hours(remaining)}</dd>
								</div>
							)}
							{remaining !== null && days !== null && days > 0 && (
								<div className="flex justify-between">
									<dt>Na pracovní den</dt>
									<dd className="font-semibold">{hours(remaining / days)}</dd>
								</div>
							)}
						</dl>
					))}
				{days !== null && (
					<p className="text-xs text-muted-foreground">
						Zbývající pracovní dny včetně dneška · {days}
					</p>
				)}
			</div>
		</div>
	);
}
