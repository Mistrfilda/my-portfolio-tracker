import { useState, type ReactNode } from 'react';
import { Announcements } from './announcements';
import { Forecasts } from './forecasts';
import {
	CalendarClock,
	CalendarDays,
	ChevronLeft,
	ChevronRight,
	Coins,
	TrendingUp,
} from 'lucide-react';
import type {
	DividendBasis,
	DividendCalendar,
	ReportsBridge,
} from '../../../../shared/reports';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import {
	money,
	months as shortMonths,
	percent,
	tone,
} from '../dashboard/format';
import { Empty, Panel, Segments } from '../dashboard/section';
import { Metric } from '../dashboard/totals';
import { ReportLayout } from './report-layout';
import { useReport } from './use-report';
import { DividendEvents, DividendHistory } from './dividend-events';

const load: ReportsBridge['dividends'] = (year, basis) =>
	window.desktop!.reports.dividends(year, basis);
const firstYear = 1900;
const whole = new Intl.NumberFormat('cs-CZ', { maximumFractionDigits: 0 });
const dateOptions = [
	{ value: 'exDate', label: 'Ex-date' },
	{ value: 'paymentDate', label: 'Datum výplaty' },
] as const;
const views = [
	{ value: 'calendar', label: 'Kalendář' },
	{ value: 'outlook', label: 'Výhled' },
	{ value: 'records', label: 'Historie' },
	{ value: 'forecasts', label: 'Predikce' },
	{ value: 'announcements', label: 'Oznámené' },
] as const;
const names = [
	'Leden',
	'Únor',
	'Březen',
	'Duben',
	'Květen',
	'Červen',
	'Červenec',
	'Srpen',
	'Září',
	'Říjen',
	'Listopad',
	'Prosinec',
];

export function DividendCenter() {
	const [year, setYear] = useState<number | null>(null);
	const [basis, setBasis] = useState<DividendBasis>('exDate');
	const [view, setView] = useState<(typeof views)[number]['value']>('calendar');
	const tabs = (
		<Segments
			label="Přehled dividend"
			options={views}
			value={view}
			onChange={setView}
		/>
	);
	if (view === 'announcements') return <Announcements tabs={tabs} />;
	if (view === 'forecasts') return <Forecasts tabs={tabs} year={year} />;
	return <CalendarReport {...{ year, setYear, basis, setBasis, view, tabs }} />;
}

function CalendarReport({
	year,
	setYear,
	basis,
	setBasis,
	view,
	tabs,
}: {
	year: number | null;
	setYear: (value: number | null) => void;
	basis: DividendBasis;
	setBasis: (value: DividendBasis) => void;
	view: 'calendar' | 'outlook' | 'records';
	tabs: ReactNode;
}) {
	const report = useReport(load, year, basis);
	const data = report.view?.data;
	const current = data
		? Number(data.generatedAt.slice(0, 4))
		: new Date().getFullYear();
	const selected = year ?? current;
	const paidLabel = basis === 'exDate' ? 'Vzniklé nároky' : 'Vyplaceno';
	return (
		<ReportLayout
			title="Dividendové centrum"
			{...report}
			controls={
				<>
					{tabs}
					<div className="flex flex-wrap gap-2 items-center">
						<div className="flex items-center gap-1">
							<Button
								variant="ghost"
								size="icon-sm"
								aria-label="Předchozí rok"
								disabled={selected <= firstYear}
								onClick={() => setYear(selected - 1)}
							>
								<ChevronLeft />
							</Button>
							<select
								aria-label="Rok dividend"
								className="rounded-lg border bg-card px-3 py-2 text-sm font-semibold"
								value={selected}
								onChange={(event) => setYear(Number(event.target.value))}
							>
								{Array.from(
									{ length: current + 1 - firstYear + 1 },
									(_, index) => current + 1 - index,
								).map((y) => (
									<option key={y}>{y}</option>
								))}
							</select>
							<Button
								variant="ghost"
								size="icon-sm"
								aria-label="Další rok"
								disabled={selected >= current + 1}
								onClick={() => setYear(selected + 1)}
							>
								<ChevronRight />
							</Button>
							{selected !== current && (
								<Button
									variant="ghost"
									size="sm"
									className="text-primary"
									onClick={() => setYear(null)}
								>
									Letos
								</Button>
							)}
						</div>
						<Segments
							label="Datum pro výpočet"
							options={dateOptions}
							value={basis}
							onChange={setBasis}
						/>
					</div>
				</>
			}
		>
			{data && (
				<>
					{(data.unknownDate > 0 || data.missingRate > 0) && (
						<div
							role="alert"
							className="rounded-lg border border-warning/40 bg-warning/5 p-3 text-sm"
						>
							{data.unknownDate > 0 && (
								<p>
									Bez data výplaty ({data.unknownDate}) · Nároky najdete v
									historii, do součtů výplat se nezapočítaly.
								</p>
							)}
							{data.missingRate > 0 && (
								<p>
									Chybějící kurzy ({data.missingRate}) · Součty jsou neúplné.
									Záznamy v původní měně zůstávají v historii.
								</p>
							)}
						</div>
					)}
					<div className="grid grid-cols-2 gap-3 min-[1100px]:grid-cols-4">
						<Metric
							label={paidLabel}
							icon={Coins}
							value={money(data.paid)}
							color="text-primary"
							caption={
								basis === 'exDate'
									? 'Čistá částka podle ex-date'
									: 'Podle termínu výplaty'
							}
						/>
						<Metric
							label="Očekáváno"
							icon={CalendarClock}
							value={money(data.expected)}
							caption={
								data.hasForecast ? 'Včetně odhadů' : 'Jen oznámené částky'
							}
						/>
						<Metric
							label={'Celkem ' + data.year}
							icon={CalendarDays}
							value={money(data.paid + data.expected)}
							caption="Včetně očekávaných částek"
						/>
						<Metric
							label="Meziročně"
							icon={TrendingUp}
							value={percent(data.growthPercent)}
							color={tone(data.growthPercent)}
							caption={
								data.year === current
									? 'Loni k dnešku ' + money(data.previous)
									: 'Rok ' + (data.year - 1) + ' · ' + money(data.previous)
							}
						/>
					</div>
					<p className="text-right text-xs text-muted-foreground">
						Přepočet do Kč kurzem k ex-date
					</p>
					{view === 'calendar' && (
						<Calendar data={data} paidLabel={paidLabel} />
					)}
					{view === 'outlook' && (
						<Panel
							title={'Výhled na rok ' + data.year}
							description={
								data.hasForecast
									? 'Oznámené částky a odhady z výchozí predikce. Přesné datum je uvedené jen u oznámených částek.'
									: 'Pro vybraný rok není dostupná dokončená predikce. Výhled zahrnuje jen oznámené částky.'
							}
						>
							<DividendEvents data={data} names={names} />
						</Panel>
					)}
					{view === 'records' && <DividendHistory data={data} names={names} />}
				</>
			)}
		</ReportLayout>
	);
}

function Calendar({
	data,
	paidLabel,
}: {
	data: DividendCalendar;
	paidLabel: string;
}) {
	const [selection, select] = useState<number | null>(null);
	const { months, year, generatedAt } = data;
	const peak = Math.max(
		1,
		...months.map((month) => month.paid + month.expected),
	);
	const start =
		year === Number(generatedAt.slice(0, 4))
			? Number(generatedAt.slice(5, 7)) - 1
			: 0;
	const next = months.findIndex(
		(month, i) => i >= start && month.items.length > 0,
	);
	const last = months.reduce(
		(index, month, i) => (month.items.length ? i : index),
		-1,
	);
	if (last === -1)
		return (
			<Empty>
				{data.records.length
					? 'Pro kalendář nejsou dostupné částky v Kč. Podrobnosti najdete v historii.'
					: 'V tomto roce nemáte evidované ani očekávané dividendy.'}
			</Empty>
		);
	const index = selection ?? (next >= 0 ? next : last);
	const active = months[index]!;
	return (
		<>
			<Panel
				title="Měsíční příjmy"
				caption="Čisté v Kč"
				actions={
					<div className="flex gap-4 text-xs text-muted-foreground">
						<span className="flex items-center gap-1.5">
							<span className="size-2.5 rounded-sm bg-chart-1" />
							{paidLabel}
						</span>
						<span className="flex items-center gap-1.5">
							<span className="size-2.5 rounded-sm bg-chart-1/35" />
							Očekáváno
						</span>
					</div>
				}
			>
				<div
					className="grid grid-cols-12 gap-1 tabular-nums"
					role="group"
					aria-label="Měsíce dividend"
				>
					{months.map(({ paid, expected }, i) => {
						const total = paid + expected;
						const label = names[i] + ' ' + year + ' · ' + money(total);
						return (
							<button
								key={i}
								aria-pressed={i === index}
								title={label}
								aria-label={label}
								onClick={() => select(i)}
								className="min-w-0 rounded-lg py-2 text-[11px] text-muted-foreground hover:bg-muted aria-pressed:bg-primary/10 aria-pressed:text-primary xl:text-xs"
							>
								<span className="block truncate font-semibold">
									{months[i]!.items.length ? whole.format(total) : '–'}
								</span>
								<span className="my-2 flex h-32 flex-col-reverse items-center border-b">
									{paid > 0 && (
										<span
											className={cn(
												'w-2/3 max-w-10 bg-chart-1',
												!expected && 'rounded-t',
											)}
											style={{ height: (paid / peak) * 100 + '%' }}
										/>
									)}
									{expected > 0 && (
										<span
											className="w-2/3 max-w-10 rounded-t bg-chart-1/35"
											style={{ height: (expected / peak) * 100 + '%' }}
										/>
									)}
								</span>
								<span className="font-medium">{shortMonths[i]}</span>
							</button>
						);
					})}
				</div>
			</Panel>
			<Panel
				title={names[index] + ' ' + year}
				caption={money(active.paid + active.expected, 'CZK', 2)}
			>
				<DividendEvents data={data} selected={index} names={names} />
			</Panel>
		</>
	);
}
