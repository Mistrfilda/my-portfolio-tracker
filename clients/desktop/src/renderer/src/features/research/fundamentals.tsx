import { useState, type ReactNode } from 'react';
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import type {
	FundamentalColumn,
	FundamentalValue,
} from '../../../../shared/insights';
import { dateTime, money, percent } from '../dashboard/format';
import { Empty, Panel, Segments } from '../dashboard/section';
import { ReportLayout, ReportSearch } from '../reports/report-layout';
import { useResource } from '../reports/use-report';
import { matches } from './format';
import { ResearchButton } from './research-dialog';

const load = () => window.desktop!.reports.fundamentals();
const decimals = new Intl.NumberFormat('cs-CZ', { maximumFractionDigits: 4 });
const displayModes = [
	{ value: 'original', label: 'Původní měna' },
	{ value: 'czk', label: 'V Kč' },
] as const;

function comparable(
	cell: FundamentalValue | undefined,
	kind: FundamentalColumn['kind'],
) {
	if (!cell) return null;
	if (kind === 'text') return cell.text;
	if (kind === 'amount') return cell.amountCzk;
	return cell.number;
}

function format(
	cell: FundamentalValue | undefined,
	kind: FundamentalColumn['kind'],
	czk: boolean,
) {
	if (!cell) return '—';
	if (kind === 'text') return cell.text ?? '—';
	if (cell.number === null) return '—';
	if (kind === 'percentage') return percent(cell.number, false);
	if (kind === 'amount') {
		const value = czk ? cell.amountCzk : cell.number;
		const currency = czk ? 'CZK' : cell.currency;
		if (value === null || currency === null) return '—';
		return money(value, currency, Math.abs(value) < 1 ? 4 : 2);
	}
	return decimals.format(cell.number);
}

export function FundamentalsTable({ tabs }: { tabs: ReactNode }) {
	const report = useResource(load);
	const data = report.view?.data;
	const [search, setSearch] = useState('');
	const [group, setGroup] = useState('');
	const [display, setDisplay] = useState<'original' | 'czk'>('original');
	const [sort, setSort] = useState({ key: 'name', ascending: true });
	const groups = [...new Set(data?.columns.map((col) => col.group))];
	const active = groups.includes(group) ? group : groups[0];
	const columns = data?.columns.filter((col) => col.group === active) ?? [];
	const selected = columns.find((col) => col.key === sort.key);
	const rows = (data?.companies ?? [])
		.filter((row) => matches(row.stock, search))
		.map((row) => ({
			...row,
			metrics: new Map(row.values.map((cell) => [cell.key, cell])),
		}));
	rows.sort((a, b) => {
		const left = selected
			? comparable(a.metrics.get(selected.key), selected.kind)
			: a.stock.name;
		const right = selected
			? comparable(b.metrics.get(selected.key), selected.kind)
			: b.stock.name;
		if (left === null || right === null)
			return Number(left === null) - Number(right === null);
		const order =
			typeof left === 'number' && typeof right === 'number'
				? left - right
				: String(left).localeCompare(String(right), 'cs', { numeric: true });
		return (
			(sort.ascending ? order : -order) ||
			a.stock.name.localeCompare(b.stock.name, 'cs')
		);
	});
	function heading(key: string, label: string) {
		const sorted = key === sort.key;
		const Icon = sorted ? (sort.ascending ? ArrowUp : ArrowDown) : ArrowUpDown;
		return (
			<th
				key={key}
				scope="col"
				aria-sort={
					sorted ? (sort.ascending ? 'ascending' : 'descending') : 'none'
				}
				className={
					key === 'name'
						? 'sticky left-0 z-10 w-48 bg-card text-left'
						: 'min-w-36 bg-card'
				}
			>
				<button
					className={
						'flex w-full items-center gap-1 px-2 py-3 hover:text-primary ' +
						(key === 'name' ? 'justify-start' : 'justify-end text-right') +
						(sorted ? ' text-primary' : '')
					}
					onClick={() =>
						setSort({
							key,
							ascending: sorted ? !sort.ascending : key === 'name',
						})
					}
				>
					{label}
					<Icon aria-hidden="true" className="size-3.5 shrink-0" />
				</button>
			</th>
		);
	}
	return (
		<ReportLayout
			title="Valuace akcií"
			{...report}
			controls={
				<>
					{tabs}
					<div className="flex items-center gap-3 flex-wrap">
						<Segments
							label="Měna ukazatelů"
							options={displayModes}
							value={display}
							onChange={setDisplay}
						/>
						<ReportSearch value={search} onChange={setSearch} />
					</div>
				</>
			}
		>
			{data && (
				<Panel
					title="Fundamentální ukazatele"
					caption={rows.length + ' / ' + data.companies.length + ' firem'}
					description="Peněžní částky se řadí podle přepočtu do Kč. Chybějící údaje jsou na konci."
					actions={
						<select
							aria-label="Skupina ukazatelů"
							className="rounded-lg border bg-card px-3 py-2 text-sm font-medium"
							value={active}
							onChange={(event) => {
								setGroup(event.target.value);
								setSort({ key: 'name', ascending: true });
							}}
						>
							{groups.map((name) => (
								<option key={name}>{name}</option>
							))}
						</select>
					}
				>
					{rows.length === 0 ? (
						<Empty>Pro zvolený výběr nejsou k dispozici žádné firmy.</Empty>
					) : (
						<div
							key={active}
							className="max-h-[calc(100vh-280px)] overflow-auto"
						>
							<table className="w-full border-separate border-spacing-0 text-right text-sm tabular-nums">
								<thead className="sticky top-0 z-20 text-xs text-muted-foreground">
									<tr>
										{heading('name', 'Společnost')}
										{columns.map((column) => heading(column.key, column.label))}
									</tr>
								</thead>
								<tbody>
									{rows.map((row) => (
										<tr
											key={row.stock.id}
											className="hover:bg-muted/40 [&>*]:border-t"
										>
											<th
												scope="row"
												className="sticky left-0 z-10 border-r bg-card text-left font-normal"
											>
												<ResearchButton stock={row.stock}>
													<span className="block w-44" title={row.stock.name}>
														<span className="block truncate font-semibold">
															{row.stock.ticker} · {row.stock.name}
														</span>
														<span className="text-xs text-muted-foreground">
															{row.importedAt
																? 'Import ' + dateTime(row.importedAt)
																: 'Bez importu'}
														</span>
													</span>
												</ResearchButton>
											</th>
											{columns.map((column) => {
												const cell = row.metrics.get(column.key);
												return (
													<td
														className="px-3 py-2 whitespace-nowrap"
														key={column.key}
													>
														{format(cell, column.kind, display === 'czk')}
													</td>
												);
											})}
										</tr>
									))}
								</tbody>
							</table>
						</div>
					)}
				</Panel>
			)}
		</ReportLayout>
	);
}
