import { useState, useCallback } from 'react';
import { useLocation } from 'react-router';
import { CalendarDays, Coins, Target } from 'lucide-react';
import {
	validScenario,
	type IndependenceInput,
	type IndependenceDefaults,
	type IndependenceProjection,
	type IndependenceSummary,
} from '../../../../shared/independence';
import { Button } from '@/components/ui/button';
import { useSession } from '@/lib/session';
import { BalanceChart } from '../assets/balance-chart';
import { GoalDialog } from '../assets/goal-dialog';
import { Figures } from '../assets/summary';
import { date, money, percent } from '../dashboard/format';
import { DataIssue, Panel } from '../dashboard/section';
import { Metric } from '../dashboard/totals';
import { field, input } from '../portfolio/entry-dialog';
import { ReportLayout } from '../reports/report-layout';
import { useResource } from '../reports/use-report';

const fields: [keyof IndependenceInput, string][] = [
	['currentPortfolioValueCzk', 'Dnešní portfolio (Kč)'],
	['targetMonthlyExpensesCzk', 'Měsíční výdaje (Kč)'],
	['monthlyContributionCzk', 'Měsíční vklad (Kč)'],
	['annualNominalReturnPercentage', 'Roční výnos (%)'],
	['annualInflationPercentage', 'Inflace (%)'],
	['annualCostPercentage', 'Roční náklady (%)'],
	['withdrawalRatePercentage', 'Roční výběr (%)'],
	['birthYear', 'Rok narození'],
	['plannedLifespanAge', 'Počítat do věku'],
];

function timeToTarget({ monthsToTarget }: IndependenceSummary) {
	if (monthsToTarget === null) return 'Mimo horizont';
	if (!monthsToTarget) return 'Splněno dnes';
	const years = Math.floor(monthsToTarget / 12);
	const months = monthsToTarget % 12;
	return [years ? years + ' r.' : '', months ? months + ' měs.' : '']
		.filter(Boolean)
		.join(' ');
}

export default function Independence() {
	const { state } = useSession();
	const location = useLocation();
	const goalId =
		location.state === state?.revision
			? new URLSearchParams(location.search).get('goalId')
			: null;
	const report = useResource(
		useCallback(() => window.desktop!.reports.independence(goalId), [goalId]),
	);
	const data = report.view?.data;
	return (
		<ReportLayout title="Finanční nezávislost" {...report}>
			{data && (
				<Calculator
					key={location.key + data.generatedAt}
					data={data}
					refresh={report.refresh}
				/>
			)}
		</ReportLayout>
	);
}

function Calculator({
	data,
	refresh,
}: {
	data: IndependenceDefaults;
	refresh: () => void;
}) {
	const original = data.saved ?? data.defaults;
	const [draft, setDraft] = useState<
		Partial<Record<keyof IndependenceInput, string>>
	>({});
	const [applied, setApplied] = useState(original);
	const [creating, setCreating] = useState(false);
	const values = { ...applied };
	for (const [key] of fields) {
		const raw = draft[key];
		if (raw !== undefined)
			values[key] = /^-?\d+(?:[,.]\d+)?$/.test(raw.trim())
				? Number(raw.trim().replace(',', '.'))
				: NaN;
	}
	const year = new Date().getFullYear();
	const valid = validScenario(values, year);
	const changed = fields.some(([key]) => applied[key] !== values[key]);
	const load = useCallback(
		() => window.desktop!.reports.projection(applied),
		[applied],
	);
	const report = useResource(validScenario(applied, year) ? load : null);
	const result = report.view?.data;
	function reset(next: IndependenceInput) {
		setDraft({});
		setApplied(next);
	}
	const historical = data.historicalAnnualizedTotalReturnPercentage;
	const start = data.historicalReturnPeriodStart;
	const end = data.historicalReturnPeriodEnd;
	const horizon = applied.birthYear + applied.plannedLifespanAge;
	return (
		<>
			<Panel
				title="Předpoklady scénáře"
				description={
					data.saved
						? 'Načteno z cíle. Přepočet začíná dnes a původní scénář zůstane uložený.'
						: 'Výchozí částky vycházejí z portfolia a posledních 12 uzavřených měsíců. Částky jsou v dnešních cenách.'
				}
				actions={
					<>
						{data.saved && (
							<Button
								variant="outline"
								size="sm"
								onClick={() => reset(original)}
							>
								Původní scénář
							</Button>
						)}
						<Button
							variant="outline"
							size="sm"
							onClick={() => reset(data.defaults)}
						>
							Hodnoty z trackeru
						</Button>
					</>
				}
			>
				<form
					className="space-y-4"
					onSubmit={(event) => {
						event.preventDefault();
						if (valid) setApplied(values);
					}}
				>
					<div className="grid grid-cols-3 gap-x-4 gap-y-3 xl:grid-cols-5">
						{fields.map(([key, label]) => (
							<label key={key} className={field}>
								{label}
								<input
									className={input}
									inputMode="decimal"
									required
									aria-invalid={!Number.isFinite(values[key])}
									value={
										draft[key] ??
										applied[key].toLocaleString('cs-CZ', {
											useGrouping: false,
											maximumFractionDigits: key.endsWith('Czk') ? 2 : 6,
										})
									}
									onChange={(event) =>
										setDraft({ ...draft, [key]: event.target.value })
									}
								/>
							</label>
						))}
						<Button
							type="submit"
							className="h-10 self-end"
							disabled={!valid || report.loading}
						>
							{report.loading ? 'Počítám…' : 'Přepočítat'}
						</Button>
					</div>
					{!valid ? (
						<p className="text-sm text-warning" role="alert">
							Zkontrolujte nezáporné částky, výnos od −100 %, inflaci nad −100
							%, náklady 0–100 % a výběr nad 0 do 100 %. Rok narození musí být
							od roku 1900 do současnosti a konečný věk 1–100 let musí dosahovat
							alespoň do letošního roku.
						</p>
					) : (
						changed && (
							<p className="text-sm text-warning" role="status">
								Výsledky níže platí pro poslední výpočet. Pro použití změn
								stiskněte Přepočítat.
							</p>
						)
					)}
				</form>
				{data.missingCurrencyConversionCount > 0 && (
					<p role="status" className="mt-3 text-sm text-warning">
						Výdaje bez dostupného kurzu byly vynechány (
						{data.missingCurrencyConversionCount}).
					</p>
				)}
			</Panel>
			{report.view?.issue && (
				<DataIssue section="Výpočet" issue={report.view.issue} />
			)}
			{result && (
				<>
					<Results
						result={result}
						horizon={horizon}
						canCreate={
							valid && !changed && !report.loading && !report.view?.issue
						}
						create={() => setCreating(true)}
					/>
					{creating && (
						<GoalDialog
							projection={{
								scenario: applied,
								target: result.summary.targetPortfolioValueCzk,
								date: result.summary.targetDate,
							}}
							onClose={() => setCreating(false)}
							refresh={refresh}
						/>
					)}
				</>
			)}
			<Panel
				title="Výchozí hodnoty z trackeru"
				collapsible
				description={
					date(data.periodStart) +
					' – ' +
					date(data.periodEnd) +
					' · měsíční průměry za 12 měsíců, výdaje bez investic'
				}
			>
				<Figures
					items={[
						['Měsíční výdaje', money(data.defaults.targetMonthlyExpensesCzk)],
						['Měsíční vklad', money(data.defaults.monthlyContributionCzk)],
						[
							'Fakturováno měsíčně',
							money(data.averageMonthlyInvoicedIncomeCzk),
						],
						['Historický roční výnos', percent(historical)],
					]}
				/>
				<p className="text-xs leading-relaxed text-muted-foreground">
					Výdaje ({data.expenseTransactionCount} transakcí) · Vklady (
					{data.contributionRecordCount} záznamů) · Příjmy (
					{data.invoicedIncomeRecordCount} záznamů).{' '}
					{historical === null
						? 'Historie nestačí pro výpočet výnosu, výchozí sazba je ' +
							percent(data.defaults.annualNominalReturnPercentage, false) +
							'.'
						: start && end
							? 'Roční TWR portfolia za období ' +
								date(start) +
								' – ' +
								date(end) +
								'.'
							: ''}
				</p>
			</Panel>
		</>
	);
}

function Results({
	result,
	horizon,
	canCreate,
	create,
}: {
	result: IndependenceProjection;
	horizon: number;
	canCreate: boolean;
	create: () => void;
}) {
	const { summary, points, comparison } = result;
	const last = points.at(-1);
	return (
		<>
			<div className="grid grid-cols-3 gap-3 xl:gap-4">
				<Metric
					label="Cílové portfolio"
					icon={Target}
					value={money(summary.targetPortfolioValueCzk)}
					caption={'Chybí ' + money(summary.portfolioGapCzk)}
				/>
				<Metric
					label="Měsíční výběr dnes"
					icon={Coins}
					value={money(summary.currentMonthlyWithdrawalCzk)}
					caption={'Pokryto ' + percent(summary.fundedPercentage, false, 1)}
				/>
				<Metric
					label="Čas do cíle"
					icon={CalendarDays}
					value={timeToTarget(summary)}
					caption={
						summary.targetDate
							? date(summary.targetDate) +
								' · věk přibližně ' +
								summary.targetAge
							: 'Cíl nevyjde do roku ' + horizon
					}
				/>
			</div>
			<Panel
				title="Vývoj portfolia"
				description={
					'Čistý reálný výnos ' +
					percent(result.netRealAnnualReturnPercentage) +
					' ročně · ' +
					percent(result.effectiveMonthlyReturnPercentage) +
					' měsíčně'
				}
				actions={
					<Button
						disabled={!canCreate || summary.targetPortfolioValueCzk <= 0}
						onClick={create}
					>
						Vytvořit cíl ze scénáře
					</Button>
				}
			>
				{points.length > 1 ? (
					<BalanceChart
						points={points.map((point) => ({
							date: point.date,
							currentValue: point.portfolioValueCzk,
							investedAmount: summary.targetPortfolioValueCzk,
						}))}
						label="Odhad hodnoty"
						reference="Cílová hodnota"
						currency="CZK"
						description="Projekce portfolia v dnešních cenách a cílová hodnota"
					/>
				) : (
					<p className="text-sm">
						{summary.monthsToTarget === 0
							? 'Dnešní portfolio už pokrývá zadané výdaje.'
							: 'Zvolený horizont končí letos.'}
					</p>
				)}
				<p className="text-xs leading-relaxed text-muted-foreground">
					{last &&
						summary.monthsToTarget === null &&
						'Odhad na konci období je ' + money(last.portfolioValueCzk) + '. '}
					Model předpokládá stálé měsíční vklady a výnos po inflaci a nákladech.
					Skutečný vývoj se může lišit.
				</p>
			</Panel>
			<Panel
				title="Porovnání výběrů"
				description="Při stejných výdajích a vkladech"
			>
				<div className="overflow-x-auto">
					<table className="w-full whitespace-nowrap text-right text-sm tabular-nums">
						<thead className="text-xs text-muted-foreground">
							<tr>
								{[
									'Roční výběr',
									'Cílové portfolio',
									'Zbývá',
									'Pokryto',
									'Čas do cíle',
									'Dosažení',
									'Věk',
								].map((label) => (
									<th className="px-2 py-2 first:text-left" key={label}>
										{label}
									</th>
								))}
							</tr>
						</thead>
						<tbody>
							{[
								summary,
								...comparison.filter(
									(row) =>
										row.withdrawalRatePercentage !==
										summary.withdrawalRatePercentage,
								),
							].map((row) => (
								<tr
									key={row.withdrawalRatePercentage}
									className={
										row === summary ? 'bg-primary/10 font-medium' : 'border-t'
									}
								>
									<th className="px-2 py-3 text-left">
										{percent(row.withdrawalRatePercentage, false)}
										{row === summary && ' · vlastní'}
									</th>
									<td className="px-2">{money(row.targetPortfolioValueCzk)}</td>
									<td className="px-2">{money(row.portfolioGapCzk)}</td>
									<td className="px-2">
										{percent(row.fundedPercentage, false, 1)}
									</td>
									<td className="px-2">{timeToTarget(row)}</td>
									<td className="px-2">
										{row.targetDate ? date(row.targetDate) : '—'}
									</td>
									<td className="px-2">{row.targetAge ?? '—'}</td>
								</tr>
							))}
						</tbody>
					</table>
				</div>
			</Panel>
		</>
	);
}
