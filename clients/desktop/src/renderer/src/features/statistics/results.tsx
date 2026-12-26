import { ChartNoAxesCombined, Wallet, Coins } from 'lucide-react';
import type { PeriodMetrics } from '../../../../shared/statistics';
import { cn } from '@/lib/utils';
import { change, money, percent, tint, tone } from '../dashboard/format';
import { Panel } from '../dashboard/section';
import { Metric } from '../dashboard/totals';
import {
	breakdownValues,
	dates,
	metricValue,
	metricDifference,
	rows,
} from './periods';

export function Results({ summary }: { summary: PeriodMetrics }) {
	const { valueChange } = breakdownValues(summary);
	return (
		<div className="grid grid-cols-3 gap-3 xl:gap-4">
			<Metric
				label="Hodnota na konci"
				icon={Wallet}
				value={money(summary.valueAtEnd)}
				caption={'Změna hodnoty ' + change(valueChange)}
			/>
			<Metric
				label="Celkový výsledek"
				icon={Coins}
				value={change(summary.totalProfit)}
				color={tone(summary.totalProfit)}
				iconColor={tint(summary.totalProfit)}
				caption="Včetně prodejů a dividend"
			/>
			<Metric
				label="Výnos (TWR)"
				icon={ChartNoAxesCombined}
				value={percent(summary.timeWeightedReturnPercent)}
				color={tone(summary.timeWeightedReturnPercent)}
				caption={
					summary.annualizedTimeWeightedReturnPercent === null
						? 'Časově vážený výnos'
						: 'Roční TWR ' +
							percent(summary.annualizedTimeWeightedReturnPercent)
				}
			/>
		</div>
	);
}

interface Period {
	from: string;
	to: string;
	summary: PeriodMetrics;
}
export function Breakdown({
	primary,
	comparison,
}: {
	primary: Period;
	comparison?: Period;
}) {
	const selected = breakdownValues(primary.summary);
	const compared = comparison && breakdownValues(comparison.summary);
	return (
		<Panel
			title={comparison ? 'Porovnání období' : 'Rozklad výsledku'}
			description={
				comparison
					? 'Rozdíl je první období minus druhé. U výnosů je uveden v procentních bodech.'
					: 'Pomlčka označuje údaj, který pro toto období není k dispozici.'
			}
		>
			<div className="overflow-x-auto">
				<table className="w-full text-right text-sm tabular-nums [&_th:first-child]:text-left [&_tr>*]:px-2 [&_tr>*]:py-2.5">
					<thead className="text-xs text-muted-foreground">
						<tr>
							<th scope="col">Ukazatel</th>
							<th scope="col" className="font-medium">
								{dates(primary)}
							</th>
							{comparison && (
								<>
									<th scope="col" className="font-medium">
										{dates(comparison)}
									</th>
									<th scope="col" className="font-medium">
										Rozdíl
									</th>
								</>
							)}
						</tr>
					</thead>
					<tbody>
						{rows.map(([key, label, kind]) => {
							const current = selected[key];
							const reference = compared?.[key] ?? null;
							const showDirection = kind === 'amount' || kind === 'rate';
							const delta =
								current === null || reference === null
									? null
									: current - reference;
							return (
								<tr
									key={key}
									className={cn(
										'border-t border-border/60',
										key === 'totalProfit' && 'bg-primary/5 font-semibold',
										(key === 'periodProfit' ||
											key === 'timeWeightedReturnPercent') &&
											'border-t-2',
									)}
								>
									<th
										scope="row"
										className={cn(
											'text-xs font-medium lg:text-sm',
											key === 'totalProfit' && 'font-semibold',
										)}
									>
										{label}
									</th>
									<td
										className={cn(
											'whitespace-nowrap',
											showDirection && tone(current),
										)}
									>
										{metricValue(current, kind)}
									</td>
									{comparison && (
										<>
											<td className="whitespace-nowrap text-muted-foreground">
												{metricValue(reference, kind)}
											</td>
											<td
												className={cn(
													'whitespace-nowrap',
													showDirection && tone(delta),
												)}
											>
												{metricDifference(current, reference, kind)}
											</td>
										</>
									)}
								</tr>
							);
						})}
					</tbody>
				</table>
			</div>
		</Panel>
	);
}
