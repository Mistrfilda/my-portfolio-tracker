import { useCallback, useState, type ReactNode } from 'react';
import { CalendarClock, CalendarDays, Coins } from 'lucide-react';
import type {
	DividendScenario,
	ForecastAmount,
	ForecastDetail,
	ForecastStock,
	ForecastTotals,
} from '../../../../shared/insights';
import type { Currency } from '../../../../shared/dashboard';
import { cn } from '@/lib/utils';
import { dateTime, money, months } from '../dashboard/format';
import { DataIssue, Empty, Panel } from '../dashboard/section';
import { Metric } from '../dashboard/totals';
import { ReportLayout, ReportSearch } from './report-layout';
import { useResource } from './use-report';
import { matches } from '../research/format';

const load = () => window.desktop!.reports.forecasts();
const states = {
	pending: 'Čeká na výpočet',
	recalculating: 'Čeká na přepočet',
	recalculating_in_progress: 'Přepočítává se',
	finished: 'Vypočítáno',
};

function scenarioLabel(item: DividendScenario) {
	return [
		item.year,
		item.trend,
		item.isDefault ? 'Výchozí' : null,
		item.state !== 'finished' ? states[item.state] : null,
	]
		.filter(Boolean)
		.join(' · ');
}

function useForecast(id: string | undefined) {
	const retrieve = useCallback(
		() => window.desktop!.reports.forecast(id!),
		[id],
	);
	return useResource(id ? retrieve : null);
}

export function Forecasts({
	tabs,
	year,
}: {
	tabs: ReactNode;
	year: number | null;
}) {
	const report = useResource(load);
	const data = report.view?.data;
	const [selected, setSelected] = useState('');
	const scenarios = (data?.items ?? [])
		.slice()
		.sort(
			(a, b) =>
				b.year - a.year ||
				Number(b.isDefault) - Number(a.isDefault) ||
				a.trend.localeCompare(b.trend, 'cs'),
		);
	const active =
		scenarios.find((item) => item.id === selected) ??
		scenarios.find(
			(item) => item.year === (year ?? new Date().getFullYear()),
		) ??
		scenarios[0];
	const detail = useForecast(active?.id);
	const snapshot = detail.view?.data;
	const scenario = snapshot?.scenario ?? active;
	return (
		<ReportLayout
			title="Dividendové centrum"
			{...report}
			loading={report.loading || detail.loading}
			refresh={() => {
				report.refresh();
				detail.refresh();
			}}
			controls={
				<>
					{tabs}
					{active && (
						<label className="flex items-center gap-2 text-sm">
							Scénář
							<select
								className="max-w-96 rounded-lg border bg-card px-3 py-2 font-medium"
								value={active.id}
								onChange={(event) => setSelected(event.target.value)}
							>
								{scenarios.map((item) => (
									<option key={item.id} value={item.id}>
										{scenarioLabel(item)}
									</option>
								))}
							</select>
						</label>
					)}
				</>
			}
		>
			{data && !active && (
				<Empty>Zatím nemáte uloženou žádnou predikci dividend.</Empty>
			)}
			{detail.view?.issue && (
				<DataIssue issue={detail.view.issue} stale={!!snapshot} />
			)}
			{scenario && (
				<div className="flex items-center justify-between gap-3 flex-wrap">
					<h2 className="text-base font-semibold">
						{scenario.trend} · {scenario.year}
						{scenario.isDefault && (
							<span className="ml-2 rounded-md bg-primary/10 px-2 py-1 text-xs text-primary">
								Výchozí
							</span>
						)}
					</h2>
					<p className="text-xs text-muted-foreground">
						{states[scenario.state]}
						{scenario.calculatedAt &&
							' · Poslední výpočet ' + dateTime(scenario.calculatedAt)}
					</p>
				</div>
			)}
			{snapshot &&
				(snapshot.records.length ? (
					<Scenario key={snapshot.scenario.id} detail={snapshot} />
				) : (
					<Empty>Pro tento scénář zatím nejsou vypočtené dividendy.</Empty>
				))}
		</ReportLayout>
	);
}

function Scenario({ detail }: { detail: ForecastDetail }) {
	const { totalCzk, byCurrency, records } = detail;
	const [search, setSearch] = useState('');
	const rows = records
		.filter((row) => matches(row.stock, search))
		.sort((a, b) => a.stock.name.localeCompare(b.stock.name, 'cs'));
	return (
		<>
			<div className="grid grid-cols-3 gap-3">
				<Metric
					icon={Coins}
					label="Obdrženo"
					value={money(totalCzk.received.net, 'CZK', 2)}
					caption={'Hrubá částka ' + money(totalCzk.received.gross, 'CZK', 2)}
				/>
				<Metric
					icon={CalendarClock}
					label="Zbývá"
					value={money(totalCzk.remaining.net, 'CZK', 2)}
					caption={'Hrubá částka ' + money(totalCzk.remaining.gross, 'CZK', 2)}
				/>
				<Metric
					icon={CalendarDays}
					label="Za celý rok"
					color="text-primary"
					value={money(totalCzk.annual.net, 'CZK', 2)}
					caption={'Hrubá částka ' + money(totalCzk.annual.gross, 'CZK', 2)}
				/>
			</div>
			<Monthly detail={detail} />
			<Panel
				title="Podle společností"
				caption={rows.length + ' / ' + records.length}
				description="Rozbalením řádku zobrazíte měsíce výplat a výpočet na akcii."
				actions={<ReportSearch value={search} onChange={setSearch} />}
			>
				{rows.length === 0 ? (
					<Empty>Žádná společnost neodpovídá hledání.</Empty>
				) : (
					<div className="overflow-x-auto">
						<div className="min-w-[590px]">
							<TotalsHeader label="Společnost" />
							{rows.map((row) => (
								<Company key={row.stock.id} row={row} />
							))}
						</div>
					</div>
				)}
			</Panel>
			<Panel title="Součty podle měn">
				<TotalsHeader label="Měna" />
				{byCurrency.map((total) => (
					<div key={total.currency} className={line + ' border-t py-3'}>
						<strong>{total.currency}</strong>
						<Totals totals={total} />
					</div>
				))}
			</Panel>
		</>
	);
}

function Monthly({ detail }: { detail: ForecastDetail }) {
	const [selected, setSelected] = useState<number | null>(null);
	const current = detail.months.find((item) => item.month === selected);
	const max = Math.max(
		1,
		...detail.months.map((item) => item.totalCzk?.net ?? 0),
	);
	return (
		<Panel
			title="Měsíční rozpis"
			description="Vyberte měsíc pro přehled potvrzených plateb a odhadů."
			caption="Čisté částky v Kč"
		>
			<div className="grid grid-cols-4 gap-2 min-[1100px]:grid-cols-6">
				{detail.months.map((entry) => {
					const confirmed = entry.items.filter((item) => item.confirmed).length;
					return (
						<button
							key={entry.month}
							type="button"
							disabled={!entry.items.length}
							aria-expanded={entry === current}
							onClick={() =>
								setSelected(entry === current ? null : entry.month)
							}
							className={cn(
								'rounded-lg border p-3 text-left tabular-nums hover:bg-accent disabled:opacity-55 disabled:hover:bg-transparent',
								entry === current && 'border-primary bg-primary/5',
							)}
						>
							<span className="block text-xs text-muted-foreground">
								{months[entry.month - 1]}
							</span>
							<strong className="block my-1 text-sm">
								{entry.totalCzk ? money(entry.totalCzk.net) : 'Chybí kurz'}
							</strong>
							<span className="block h-1 rounded-full bg-muted">
								<span
									className="block h-full rounded-full bg-primary"
									style={{
										width:
											(Math.max(0, entry.totalCzk?.net ?? 0) / max) * 100 + '%',
									}}
								/>
							</span>
							<span className="mt-2 block text-[11px] text-muted-foreground">
								{entry.items.length
									? confirmed +
										' potvrz. · ' +
										(entry.items.length - confirmed) +
										' odh.'
									: 'Bez výplat'}
							</span>
						</button>
					);
				})}
			</div>
			{current && (
				<div className="mt-3 rounded-lg bg-muted/40 p-3 text-sm">
					<div className="mb-2 flex items-center justify-between">
						<strong>
							{months[current.month - 1]} · {detail.scenario.year}
						</strong>
						{current.totalCzk ? (
							<Amount value={current.totalCzk} currency="CZK" />
						) : (
							<span className="text-warning">
								Chybí kurz pro přepočet do Kč.
							</span>
						)}
					</div>
					{current.items.map((item, index) => (
						<div key={index} className="flex items-center gap-3 border-t py-2">
							<span className="flex-1 truncate">
								{item.stock.name} · {item.stock.ticker}
							</span>
							<span
								className={cn(
									'text-xs',
									item.confirmed ? 'text-positive' : 'text-warning',
								)}
							>
								{item.confirmed ? 'Potvrzeno' : 'Odhad'}
							</span>
							<Amount value={item.amount} currency={item.currency} />
						</div>
					))}
				</div>
			)}
		</Panel>
	);
}

const line =
	'grid grid-cols-[1.4fr_repeat(3,1fr)] items-center gap-2 text-sm tabular-nums';

function TotalsHeader({ label }: { label: string }) {
	return (
		<div className={line + ' text-right text-xs text-muted-foreground pb-2'}>
			<span className="text-left">{label}</span>
			<span>Obdrženo</span>
			<span>Zbývá</span>
			<span>Celkem</span>
		</div>
	);
}
function Amount({
	value,
	currency,
	decimals = 2,
}: {
	value: ForecastAmount;
	currency: Currency;
	decimals?: number;
}) {
	return (
		<span className="text-right whitespace-nowrap tabular-nums">
			<span className="block font-medium">
				{money(value.net, currency, decimals)}
			</span>
			<span className="text-xs text-muted-foreground">
				Hrubá {money(value.gross, currency, decimals)}
			</span>
		</span>
	);
}
function Totals({ totals }: { totals: ForecastTotals }) {
	return (
		<>
			{[totals.received, totals.remaining, totals.annual].map((val, i) => (
				<Amount key={i} value={val} currency={totals.currency} />
			))}
		</>
	);
}
function monthNames(values: number[]) {
	return values.map((value) => months[value - 1]).join(', ') || '—';
}
function Company({ row }: { row: ForecastStock }) {
	const { stock, totals, customNet, customGross, special } = row;
	const currency = totals.currency;
	return (
		<details className="group border-t">
			<summary
				className={line + ' cursor-pointer rounded-lg py-3 hover:bg-muted/40'}
			>
				<span className="min-w-0">
					<span className="block truncate font-semibold" title={stock.name}>
						<span className="mr-1 inline-block group-open:rotate-90">›</span>
						{stock.name}
					</span>
					<span className="text-xs text-muted-foreground">
						{stock.ticker} · {row.pieces} ks
					</span>
				</span>
				<Totals totals={totals} />
			</summary>
			<div className="mb-2 space-y-3 rounded-lg bg-muted/40 px-2 py-3 text-xs">
				<div className={line}>
					<strong>Na akcii</strong>
					{[
						row.receivedPerShare,
						row.remainingPerShare,
						row.annualPerShare,
					].map((val, i) => (
						<Amount key={i} value={val} currency={currency} decimals={4} />
					))}
				</div>
				<div className="flex flex-wrap gap-4 text-muted-foreground">
					<span>Obvykle · {monthNames(row.usualMonths)}</span>
					<span>Obdrženo · {monthNames(row.receivedMonths)}</span>
					{customNet !== null && (
						<span>Vlastní čistá · {money(customNet, currency, 4)}</span>
					)}
					{customGross !== null && (
						<span>Vlastní hrubá · {money(customGross, currency, 4)}</span>
					)}
					{special !== null && (
						<span>Mimořádná · {money(special, currency, 4)}</span>
					)}
				</div>
			</div>
		</details>
	);
}
