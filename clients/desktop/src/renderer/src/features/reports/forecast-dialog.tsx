import { useState } from 'react';
import { RotateCcw } from 'lucide-react';
import {
	dividendTrends,
	type DividendScenario,
	type DividendTrend,
	type ForecastStock,
} from '../../../../shared/insights';
import type { PlanningReceipt } from '../../../../shared/portfolio';
import { Button } from '@/components/ui/button';
import {
	AmountField,
	EntryDialog,
	field,
	input,
	type EntryActions,
} from '../portfolio/entry-dialog';
import { decimal } from '../portfolio/inputs';

const trends: Record<DividendTrend, string> = {
	neutral: 'Neutrální',
	optimistic_15: 'Optimistický +15 %',
	optimistic_30: 'Optimistický +30 %',
	pessimistic_15: 'Pesimistický −15 %',
	pessimistic_30: 'Pesimistický −30 %',
};

export type ForecastAction =
	| { type: 'create'; year: number }
	| { type: 'edit' | 'default' | 'recalculate'; scenario: DividendScenario }
	| { type: 'all' }
	| { type: 'estimate'; scenario: DividendScenario; row: ForecastStock };

type Actions = EntryActions<PlanningReceipt>;

export function ForecastDialog({
	action,
	...actions
}: Actions & { action: ForecastAction }) {
	if (action.type === 'estimate') {
		return (
			<EstimateDialog
				{...actions}
				scenario={action.scenario}
				row={action.row}
			/>
		);
	}
	if (action.type === 'create' || action.type === 'edit') {
		return (
			<ScenarioDialog
				{...actions}
				scenario={action.type === 'edit' ? action.scenario : null}
				year={action.type === 'create' ? action.year : action.scenario.year}
			/>
		);
	}
	if (action.type === 'all') {
		return (
			<EntryDialog
				{...actions}
				title="Přepočítat všechny aktivní scénáře?"
				description="Do fronty se zařadí vaše scénáře pro aktuální a následující roky. Vlastní odhady zůstanou zachované."
				submitLabel="Přepočítat všechny"
				save={() => window.desktop!.portfolio.recalculateAll()}
			/>
		);
	}
	const { id, trend, year } = action.scenario;
	const makeDefault = action.type === 'default';
	return (
		<EntryDialog
			{...actions}
			title={makeDefault ? 'Nastavit výchozí scénář?' : 'Přepočítat scénář?'}
			description={
				makeDefault
					? 'Scénář „' +
						trend +
						'“ bude výchozí pro rok ' +
						year +
						'. Po výpočtu se jeho odhady promítnou do dividendového kalendáře.'
					: 'Scénář „' +
						trend +
						'“ pro rok ' +
						year +
						' se přepočítá podle aktuálních pozic a dividend. Vlastní odhady zůstanou zachované.'
			}
			submitLabel={makeDefault ? 'Nastavit jako výchozí' : 'Přepočítat'}
			save={() =>
				makeDefault
					? window.desktop!.portfolio.setDefaultScenario(id)
					: window.desktop!.portfolio.recalculateScenario(id)
			}
		/>
	);
}

function ScenarioDialog({
	scenario,
	year,
	...actions
}: Actions & { scenario: DividendScenario | null; year: number }) {
	const currentYear = new Date().getFullYear();
	const years = Array.from(
		{ length: currentYear + 2 - 2025 },
		(_, i) => currentYear + 1 - i,
	);
	const [selectedYear, setYear] = useState(
		years.includes(year) ? year : currentYear,
	);
	const [trendCode, setTrend] = useState<DividendTrend>(
		scenario?.trendCode ?? 'neutral',
	);
	return (
		<EntryDialog
			{...actions}
			title={scenario ? 'Upravit scénář' : 'Nový scénář dividend'}
			description="Trend upraví výchozí odhad pravidelné dividendy. Pro jednotlivé společnosti můžete zadat vlastní částky."
			submitLabel={scenario ? 'Uložit a přepočítat' : 'Vytvořit a vypočítat'}
			save={
				scenario?.trendCode === trendCode
					? null
					: () =>
							window.desktop!.portfolio.saveScenario({
								id: scenario?.id ?? null,
								year: selectedYear,
								trendCode,
							})
			}
		>
			<div className="grid grid-cols-[1fr_2fr] gap-3">
				<label className={field}>
					Rok
					<select
						className={input}
						disabled={!!scenario}
						value={selectedYear}
						onChange={(event) => setYear(Number(event.target.value))}
					>
						{years.map((item) => (
							<option key={item}>{item}</option>
						))}
					</select>
				</label>
				<label className={field}>
					Trend
					<select
						className={input}
						value={trendCode}
						onChange={(event) => {
							const code = dividendTrends.find(
								(item) => item === event.target.value,
							);
							if (code) setTrend(code);
						}}
					>
						{dividendTrends.map((code) => (
							<option key={code} value={code}>
								{trends[code]}
							</option>
						))}
					</select>
				</label>
			</div>
		</EntryDialog>
	);
}

const blank = { customNet: '', customGross: '', special: '', specialGross: '' };
function EstimateDialog({
	row,
	scenario,
	...actions
}: Actions & { row: ForecastStock; scenario: DividendScenario }) {
	const [values, setValues] = useState({
		customNet: row.customNet?.toString() ?? '',
		customGross: row.customGross?.toString() ?? '',
		special: row.special?.toString() ?? '',
		specialGross: row.specialGross?.toString() ?? '',
	});
	const valid = Object.values(values).every(
		(value) => !value || decimal(value, true) !== null,
	);
	function amount(key: keyof typeof values, label: string) {
		return (
			<AmountField
				label={label}
				optional
				allowZero
				value={values[key]}
				onChange={(value) => setValues({ ...values, [key]: value })}
			/>
		);
	}
	return (
		<EntryDialog
			{...actions}
			title={'Vlastní odhad · ' + row.stock.ticker}
			description={
				row.stock.name +
				' · ' +
				scenario.trend +
				' · ' +
				scenario.year +
				' · ' +
				row.totals.currency +
				' na akcii'
			}
			submitLabel="Uložit a přepočítat"
			save={
				valid
					? () =>
							window.desktop!.portfolio.saveEstimate({
								scenarioId: scenario.id,
								recordId: row.recordId,
								customNet: decimal(values.customNet, true),
								customGross: decimal(values.customGross, true),
								special: decimal(values.special, true),
								specialGross: decimal(values.specialGross, true),
							})
					: null
			}
		>
			<div>
				<p className="mb-2 font-semibold">
					Pravidelná dividenda za jednu výplatu
				</p>
				<div className="grid grid-cols-2 gap-3">
					{amount('customNet', 'Čistá dividenda')}
					{amount('customGross', 'Hrubá dividenda')}
				</div>
			</div>
			<div>
				<p className="mb-2 font-semibold">Mimořádné dividendy za celý rok</p>
				<div className="grid grid-cols-2 gap-3">
					{amount('special', 'Čistá celkem')}
					{amount('specialGross', 'Hrubá celkem')}
				</div>
			</div>
			<p className="text-xs leading-relaxed text-muted-foreground">
				Stačí zadat čistou nebo hrubou částku. Druhou nechte prázdnou pro
				dopočet podle daně společnosti. Nula se uloží jako vlastní odhad.
			</p>
			<Button
				type="button"
				variant="outline"
				size="sm"
				onClick={() => setValues(blank)}
			>
				<RotateCcw aria-hidden="true" /> Obnovit automatický odhad
			</Button>
		</EntryDialog>
	);
}
