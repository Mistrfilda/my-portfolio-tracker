import { useState, type ReactNode } from 'react';
import { useLocation } from 'react-router';
import { ArrowLeftRight } from 'lucide-react';
import type { StatisticPeriod } from '../../../../shared/statistics';
import { Button } from '@/components/ui/button';
import { Empty, Segments } from '../dashboard/section';
import { ReportLayout } from '../reports/report-layout';
import { useResource } from '../reports/use-report';
import { dates, initialPeriods, periodId, periodName } from './periods';
import { Results, Breakdown } from './results';
import { MonthlyChart } from './monthly-chart';
import { Archive } from './archive';

const views = [
	{ value: 'performance', label: 'Výkonnost' },
	{ value: 'archive', label: 'Uložené přehledy' },
] as const;
const load = () => window.desktop!.reports.statistics();

export default function Statistics() {
	const [view, setView] =
		useState<(typeof views)[number]['value']>('performance');
	const tabs = (
		<Segments
			label="Statistiky portfolia"
			options={views}
			value={view}
			onChange={setView}
		/>
	);
	return view === 'performance' ? (
		<Performance tabs={tabs} />
	) : (
		<Archive tabs={tabs} />
	);
}

function Performance({ tabs }: { tabs: ReactNode }) {
	const report = useResource(load);
	const data = report.view?.data;
	return (
		<ReportLayout title="Statistiky portfolia" controls={tabs} {...report}>
			{data &&
				(data.items.length ? (
					<Comparison items={data.items} />
				) : (
					<Empty>
						Pro porovnání zatím nejsou uložené žádné statistiky portfolia.
					</Empty>
				))}
		</ReportLayout>
	);
}

function Comparison({ items }: { items: StatisticPeriod[] }) {
	const { search } = useLocation();
	const [selection, setSelection] = useState(() =>
		initialPeriods(items, search),
	);
	const primary =
		items.find((item) => periodId(item) === selection.primary) ?? items[0]!;
	const comparison = items.find(
		(item) => periodId(item) === selection.comparison && item !== primary,
	);
	const choose = (id: string) =>
		setSelection({
			primary: id,
			comparison:
				id === selection.comparison ? periodId(primary) : selection.comparison,
		});
	function chooseFromChart(period: StatisticPeriod) {
		if (!comparison || primary.month !== comparison.month) {
			choose(periodId(period));
			return;
		}
		const matched = items.find(
			(item) => item.year === comparison.year && item.month === period.month,
		);
		setSelection({
			primary: periodId(period),
			comparison: matched ? periodId(matched) : '',
		});
	}
	const options = items.map((item) => (
		<option key={periodId(item)} value={periodId(item)}>
			{periodName(item)}
		</option>
	));
	const selectClass = 'rounded-lg border bg-card px-3 py-2 text-sm font-medium';
	return (
		<>
			<div className="flex flex-wrap items-center gap-3 text-sm">
				<label className="flex items-center gap-2">
					Období
					<select
						className={selectClass}
						value={periodId(primary)}
						onChange={(event) => choose(event.target.value)}
					>
						{options}
					</select>
				</label>
				{comparison && (
					<Button
						aria-label="Prohodit období"
						title="Prohodit období"
						size="icon-sm"
						variant="outline"
						onClick={() => choose(periodId(comparison))}
					>
						<ArrowLeftRight aria-hidden="true" />
					</Button>
				)}
				<label className="flex items-center gap-2">
					Porovnat s
					<select
						className={selectClass}
						value={comparison ? periodId(comparison) : ''}
						onChange={(event) =>
							setSelection({
								primary: periodId(primary),
								comparison: event.target.value,
							})
						}
					>
						<option value="">Bez porovnání</option>
						{items
							.filter((item) => item !== primary)
							.map((item) => (
								<option key={periodId(item)} value={periodId(item)}>
									{periodName(item)}
								</option>
							))}
					</select>
				</label>
				<span className="ml-auto text-xs text-muted-foreground">
					{dates(primary)}
				</span>
			</div>
			<Results summary={primary.summary} />
			<MonthlyChart
				items={items}
				primary={primary}
				comparison={comparison}
				choose={chooseFromChart}
			/>
			<Breakdown primary={primary} comparison={comparison} />
		</>
	);
}
