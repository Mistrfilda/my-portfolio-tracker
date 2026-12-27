import { useState } from 'react';
import { PencilLine } from 'lucide-react';
import { PortuDialog } from './portu-dialog';
import type { PortuPosition } from '../../../../shared/assets';
import { Button } from '@/components/ui/button';
import { date, money, percent, tone } from '../dashboard/format';
import { Empty, Panel, Segments } from '../dashboard/section';
import { ReportLayout } from '../reports/report-layout';
import { useResource } from '../reports/use-report';
import { AssetTotals, Figures } from './summary';
import { BalanceChart } from './balance-chart';

const load = () => window.desktop!.reports.portu();
const periods = [
	{ label: '1M', value: '30' },
	{ label: '6M', value: '183' },
	{ label: '1R', value: '365' },
	{ label: 'Vše', value: 'all' },
] as const;

export default function Portu() {
	const report = useResource(load);
	const data = report.view?.data;
	const [selected, setSelected] = useState('');
	const [editing, setEditing] = useState<PortuPosition | null>(null);
	const [saved, setSaved] = useState(false);
	const current =
		data?.items.find((position) => position.id === selected) ?? data?.items[0];
	return (
		<ReportLayout
			title="Portu"
			{...report}
			controls={
				data &&
				current && (
					<>
						<label className="flex min-w-0 items-center gap-3 text-sm font-medium">
							Portfolio
							<select
								className="min-w-0 max-w-sm truncate rounded-lg border bg-card px-3 py-2"
								value={current.id}
								onChange={(event) => {
									setSelected(event.target.value);
									setSaved(false);
								}}
							>
								{data.items.map((item) => (
									<option key={item.id} value={item.id}>
										{item.name} · {date(item.startDate)}
									</option>
								))}
							</select>
						</label>
						<Button
							size="sm"
							disabled={report.loading || !!report.view?.issue}
							onClick={() => {
								setSaved(false);
								setEditing(current);
							}}
						>
							<PencilLine aria-hidden="true" />
							Aktualizovat hodnotu
						</Button>
					</>
				)
			}
		>
			{editing && (
				<PortuDialog
					position={editing}
					onClose={() => setEditing(null)}
					refresh={report.refresh}
					onSaved={() => {
						setEditing(null);
						setSaved(true);
						report.refresh();
					}}
				/>
			)}
			{saved && (
				<p role="status" className="text-sm font-medium text-positive">
					Hodnota Portu byla uložena.
				</p>
			)}
			{data &&
				(current ? (
					<>
						<p className="text-xs text-muted-foreground">
							Souhrn všech portfolií v CZK
						</p>
						<AssetTotals total={data.total} count={data.items.length} />
						<Position key={current.id} item={current} />
					</>
				) : (
					<Empty>Na Portu zatím nemáte žádné otevřené pozice.</Empty>
				))}
		</ReportLayout>
	);
}

function Position({ item }: { item: PortuPosition }) {
	const [period, setPeriod] =
		useState<(typeof periods)[number]['value']>('all');
	const [all, setAll] = useState(false);
	const { history, amounts, currency } = item;
	const amount = (v: number) => money(v, currency, 2);
	const last = history.at(-1);
	const from =
		last && period !== 'all'
			? Date.parse(last.date) - Number(period) * 86_400_000
			: null;
	const points =
		from === null
			? history
			: history.filter((point) => Date.parse(point.date) >= from);
	const rows = points.slice().reverse();
	return (
		<>
			<Panel
				title={item.name}
				description={'Začátek investice ' + date(item.startDate)}
				actions={
					history.length > 1 && (
						<Segments
							label="Období grafu"
							value={period}
							options={periods}
							onChange={setPeriod}
						/>
					)
				}
			>
				<Figures
					items={[
						['Aktuální zůstatek', amount(amounts.currentValue)],
						['Investováno', amount(amounts.investedAmount)],
						['První vklad', amount(item.startInvestment)],
						['Měsíční navýšení', amount(item.monthlyIncrease)],
					]}
				/>
				<div className="mt-3 flex flex-wrap items-center gap-2 text-sm tabular-nums">
					<span className="text-muted-foreground">Výsledek portfolia</span>
					<strong className={tone(amounts.profit)}>
						{amount(amounts.profit)}
						{amounts.investedAmount !== 0 &&
							' · ' + percent(amounts.profitPercent)}
					</strong>
				</div>
				<BalanceChart
					points={points}
					currency={currency}
					label="Hodnota"
					reference="Investováno"
					description={'Vývoj hodnoty a vkladů · ' + item.name}
				/>
			</Panel>
			{rows.length > 0 && (
				<Panel
					title="Historie zůstatků"
					caption={'Záznamů · ' + rows.length}
					description="Uložené hodnoty za vybrané období. Poslední zápis se může lišit od aktuálního zůstatku."
					actions={
						rows.length > 5 && (
							<Button
								variant="outline"
								size="sm"
								onClick={() => setAll(!all)}
								aria-expanded={all}
							>
								{all ? 'Zobrazit posledních 5' : 'Zobrazit vše'}
							</Button>
						)
					}
				>
					<div className="overflow-x-auto">
						<table className="w-full text-right text-sm whitespace-nowrap tabular-nums [&_th]:pb-3 [&_th]:font-medium [&_td]:py-3 [&_tr>*]:px-2">
							<thead className="text-xs text-muted-foreground">
								<tr>
									<th className="text-left">Datum</th>
									<th>Hodnota</th>
									<th>Investováno</th>
									<th>Zisk / ztráta</th>
								</tr>
							</thead>
							<tbody>
								{(all ? rows : rows.slice(0, 5)).map((point) => {
									const profit = point.currentValue - point.investedAmount;
									return (
										<tr key={point.date} className="border-t">
											<td className="text-left">{date(point.date)}</td>
											<td className="font-semibold">
												{amount(point.currentValue)}
											</td>
											<td>{amount(point.investedAmount)}</td>
											<td className={tone(profit)}>{amount(profit)}</td>
										</tr>
									);
								})}
							</tbody>
						</table>
					</div>
				</Panel>
			)}
		</>
	);
}
