import { useCallback, useState } from 'react';
import { BriefcaseBusiness, CalendarDays, Clock } from 'lucide-react';
import type {
	IncomeMonth,
	WorkIncomeOverview,
} from '../../../../shared/finance';
import { cn } from '@/lib/utils';
import { money } from '../dashboard/format';
import { Empty, Panel, Segments } from '../dashboard/section';
import { Metric } from '../dashboard/totals';
import { ReportLayout } from '../reports/report-layout';
import { useResource } from '../reports/use-report';
import { hours, monthNames } from './format';
import { FinanceTrend } from './finance-trend';
import { IncomePlanner } from './income-planner';
import { YearPicker } from './period';

export default function WorkIncome() {
	const [year, setYear] = useState(() => new Date().getFullYear());
	const report = useResource(
		useCallback(() => window.desktop!.reports.workIncome(year), [year]),
	);
	const data = report.view?.data;
	const current = data?.items.find((i) => i.month === data.currentMonth);
	const plan =
		data?.plan ??
		(data && current
			? {
					...current,
					today: data.generatedAt.slice(0, 10),
					workingDays: [],
					calendarDays: 1,
					milestones: [],
					hourOptions: [],
					goal: data.goal,
				}
			: null);
	return (
		<ReportLayout
			title="Příjmy z práce"
			{...report}
			controls={<YearPicker year={year} onChange={setYear} />}
		>
			{plan && (
				<IncomePlanner
					key={plan.today}
					plan={plan}
					legacyDays={data?.plan ? null : (data?.workingDaysLeft ?? null)}
				/>
			)}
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
	const [view, setView] = useState<'money' | 'time'>('money');
	const series = (items: IncomeMonth[]) => {
		const values = Array<number | null>(12).fill(null);
		for (const item of items)
			values[item.month - 1] = view === 'time' ? item.hours : item.amount;
		return values;
	};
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
			{data.previous && (
				<FinanceTrend
					year={data.year}
					count={Math.max(...data.items.map((item) => item.month))}
					current={series(data.items)}
					previous={series(data.previous)}
					time={view === 'time'}
					actions={
						<Segments
							label="Metrika příjmů"
							options={[
								{ value: 'money', label: 'Příjem' },
								{ value: 'time', label: 'Hodiny' },
							]}
							value={view}
							onChange={setView}
						/>
					}
				/>
			)}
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
													width: Math.max(0, (item.amount / peak) * 100) + '%',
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
		</>
	);
}
