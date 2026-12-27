import { useCallback, useState } from 'react';
import { Calculator, Coins, Landmark } from 'lucide-react';
import type { TaxOverview, TaxSnapshot } from '../../../../shared/finance';
import { cn } from '@/lib/utils';
import { Figures } from '../assets/summary';
import { date, dateTime, money } from '../dashboard/format';
import { Empty, Panel } from '../dashboard/section';
import { Metric } from '../dashboard/totals';
import { ReportLayout } from '../reports/report-layout';
import { useResource } from '../reports/use-report';
import { YearPicker } from './period';

export default function Taxes() {
	const [year, setYear] = useState(() => new Date().getFullYear());
	const report = useResource(
		useCallback(() => window.desktop!.reports.taxes(year), [year]),
	);
	const data = report.view?.data;
	return (
		<ReportLayout
			title="Daně a odvody"
			{...report}
			controls={
				<>
					<YearPicker year={year} onChange={setYear} />
					{data?.snapshot && (
						<span className="text-xs text-muted-foreground">
							{data.snapshot.openYear ? 'Průběžný odhad' : 'Roční přehled'} k{' '}
							{date(data.snapshot.asOfDate)}
							{data.processedAt &&
								' · Zpracováno ' + dateTime(data.processedAt)}
						</span>
					)}
				</>
			}
		>
			{data && <Overview data={data} />}
		</ReportLayout>
	);
}

function Overview({ data }: { data: TaxOverview }) {
	const { latestStatus, snapshot } = data;
	return (
		<>
			{latestStatus && latestStatus !== 'completed' && (
				<p
					role="status"
					className="rounded-lg border border-warning/30 bg-warning/5 px-4 py-3 text-sm"
				>
					{latestStatus === 'failed'
						? 'Poslední výpočet selhal.'
						: latestStatus === 'queued'
							? 'Nový výpočet čeká ve frontě.'
							: 'Probíhá nový výpočet.'}
					{snapshot &&
						' Zobrazené částky pocházejí z posledního dokončeného výpočtu.'}
				</p>
			)}
			{snapshot ? (
				<Calculation data={snapshot} />
			) : (
				<Empty>
					Za rok {data.year} zatím není k dispozici dokončený přehled.
					{!latestStatus && ' Vytvořit ho můžete ve webové aplikaci.'}
				</Empty>
			)}
		</>
	);
}

function Calculation({ data }: { data: TaxSnapshot }) {
	return (
		<>
			<div className="grid grid-cols-3 gap-3">
				<Metric
					featured
					label={
						data.openYear ? 'Připravit na vyúčtování' : 'Celkem k doplatku'
					}
					icon={Coins}
					value={money(data.reserve)}
					caption={
						data.reserveTargetDate
							? 'Do ' + date(data.reserveTargetDate)
							: 'Součet doplatků bez přeplatků'
					}
				/>
				<Metric
					label="Roční povinnost"
					icon={Calculator}
					value={money(data.liability)}
					caption="Daň a obě pojištění"
					iconColor="bg-chart-2/10 text-chart-2"
				/>
				<Metric
					label="Uhrazené zálohy"
					icon={Landmark}
					value={money(data.paid)}
					caption={
						data.openYear
							? 'Zbývá na zálohách ' + money(data.remaining)
							: 'Započteno za celý rok'
					}
				/>
			</div>
			{(data.estimatedRules || data.warnings.length > 0) && (
				<div className="space-y-1 rounded-xl border border-warning/30 bg-warning/5 p-4 text-sm leading-6 [overflow-wrap:anywhere]">
					<h2 className="font-semibold">
						{data.estimatedRules
							? 'Výpočet používá odhadované parametry'
							: 'Upozornění k výpočtu'}
					</h2>
					{data.warnings.map((message, i) => (
						<p key={i}>{message}</p>
					))}
				</div>
			)}
			<Panel
				title="Vyúčtování podle institucí"
				caption={'Očekávané přeplatky · ' + money(data.overpayments)}
			>
				<div className="overflow-x-auto">
					<table className="w-full text-right text-sm tabular-nums">
						<thead className="text-xs text-muted-foreground">
							<tr>
								<th className="pb-3 text-left">Instituce</th>
								<th className="pb-3 pl-3">Povinnost</th>
								<th className="pb-3 pl-3">Uhrazeno</th>
								{data.openYear && (
									<th className="pb-3 pl-3">Zbývající zálohy</th>
								)}
								<th className="pb-3 pl-3">Vyúčtování</th>
							</tr>
						</thead>
						<tbody className="divide-y">
							{data.institutions.map((item) => (
								<tr key={item.name}>
									<th className="py-3 text-left font-medium" scope="row">
										{item.name}
									</th>
									<td className="pl-3 whitespace-nowrap">
										{money(item.liability)}
									</td>
									<td className="pl-3 whitespace-nowrap">{money(item.paid)}</td>
									{data.openYear && (
										<td className="pl-3 whitespace-nowrap">
											{money(item.remaining)}
										</td>
									)}
									<td
										className={cn(
											'pl-3 font-semibold whitespace-nowrap',
											item.settlement > 0
												? 'text-warning'
												: item.settlement < 0 && 'text-positive',
										)}
									>
										{item.settlement === 0
											? 'Vyrovnáno'
											: (item.settlement > 0 ? 'Doplatek ' : 'Přeplatek ') +
												money(Math.abs(item.settlement))}
									</td>
								</tr>
							))}
						</tbody>
					</table>
				</div>
				<h3 className="mt-2 mb-3 border-t pt-4 text-sm font-semibold">
					Nové zálohy po podání
				</h3>
				<div className="grid grid-cols-3 gap-3">
					{data.institutions.map((item) => (
						<div
							key={item.name}
							className="rounded-xl bg-muted/50 p-3 text-xs leading-5 text-muted-foreground"
						>
							<p className="font-medium text-foreground">{item.name}</p>
							<p className="my-1 text-base font-semibold text-foreground">
								{item.nextAdvance ? money(item.nextAdvance) : 'Bez záloh'}
							</p>
							{item.nextAdvance > 0 && (
								<>
									<p>{item.periodicity}</p>
									<p>{item.effectiveFrom}</p>
								</>
							)}
						</div>
					))}
				</div>
			</Panel>
			<Panel title="Podklady pro výpočet" collapsible>
				<div className="space-y-3">
					<Figures
						items={[
							['Přijaté příjmy z práce', money(data.receivedIncome)],
							[
								data.openYear
									? data.customForecast
										? 'Vlastní odhad příjmů'
										: 'Roční odhad příjmů'
									: 'Roční příjmy',
								money(data.annualIncome),
							],
							['Paušální výdaje', money(data.expenses)],
							['Základ § 7', money(data.businessBase)],
						]}
					/>
					<Figures
						items={[
							['Prodeje akcií', money(data.stockProceeds)],
							['Základ § 10', money(data.stockBase)],
							['České dividendy', money(data.domesticDividends)],
							['Zahraniční dividendy', money(data.foreignDividends)],
							['Daň sražená v zahraničí', money(data.foreignWithheld)],
							['Odpočty celkem', money(data.deductions)],
							['Z toho uznatelné dary', money(data.deductibleDonations)],
							['Zaokrouhlený základ daně', money(data.taxBase)],
							['Vyměřovací základ ZP', money(data.healthBase)],
							['Vyměřovací základ ČSSZ', money(data.socialBase)],
						]}
					/>
				</div>
			</Panel>
			<Panel title="Platby a dary" collapsible>
				{data.payments.length || data.donations.length ? (
					<>
						{data.payments.length > 0 && (
							<ul className="divide-y">
								{data.payments.map((payment, i) => (
									<li
										className="flex items-center gap-3 py-2 text-sm tabular-nums"
										key={i}
									>
										<span className="w-24 shrink-0 text-muted-foreground">
											{date(payment.date)}
										</span>
										<span className="flex-1">{payment.role}</span>
										{payment.advance && (
											<span className="text-xs text-muted-foreground">
												Započtená záloha
											</span>
										)}
										<span className="font-semibold">
											{money(payment.amount)}
										</span>
									</li>
								))}
							</ul>
						)}
						{data.donations.length > 0 && (
							<>
								<h3 className="mb-2 text-sm font-semibold not-first:mt-4">
									Dary včetně darů z bankovních plateb
								</h3>
								<ul className="divide-y">
									{data.donations.map((donation, i) => (
										<li
											className="flex gap-3 py-2 text-sm tabular-nums"
											key={i}
										>
											<span className="w-24 shrink-0 text-muted-foreground">
												{date(donation.date)}
											</span>
											<span className="flex-1 [overflow-wrap:anywhere]">
												{donation.recipient}
											</span>
											<span className="font-semibold">
												{money(donation.amount)}
											</span>
										</li>
									))}
								</ul>
							</>
						)}
					</>
				) : (
					<Empty>V přehledu nejsou žádné platby ani dary.</Empty>
				)}
			</Panel>
		</>
	);
}
