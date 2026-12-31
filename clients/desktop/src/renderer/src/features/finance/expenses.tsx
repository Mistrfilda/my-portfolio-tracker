import { useCallback, useState } from 'react';
import {
	ChevronDown,
	Landmark,
	ReceiptText,
	ShoppingBag,
	TrendingUp,
} from 'lucide-react';
import type { ExpenseOverview, ExpenseItem } from '../../../../shared/finance';
import { Button } from '@/components/ui/button';
import { FinanceTrend } from './finance-trend';
import { normalize } from '../stocks/filter';
import { date, money, percent, change } from '../dashboard/format';
import { Empty, Panel } from '../dashboard/section';
import { Metric } from '../dashboard/totals';
import { ReportLayout } from '../reports/report-layout';
import { useResource } from '../reports/use-report';
import { MonthPicker, YearPicker } from './period';

export default function Expenses() {
	const [year, setYear] = useState(() => new Date().getFullYear());
	const [month, setMonth] = useState<number | null>(null);
	const report = useResource(
		useCallback(
			() => window.desktop!.reports.expenses(year, month),
			[year, month],
		),
	);
	const data = report.view?.data;
	return (
		<ReportLayout
			title="Přehled výdajů"
			{...report}
			controls={
				<>
					<div className="flex items-center gap-2">
						<YearPicker year={year} onChange={setYear} />
						<MonthPicker month={month} onChange={setMonth} />
					</div>
					<span className="text-xs text-muted-foreground">
						Podle data zaúčtování
					</span>
				</>
			}
		>
			{data && <Overview data={data} />}
		</ReportLayout>
	);
}

function Overview({ data }: { data: ExpenseOverview }) {
	const [selected, setSelected] = useState<number | null>(null);
	const [query, setQuery] = useState('');
	const [account, setAccount] = useState('');
	const [investments, include] = useState(false);
	const { trend } = data;
	const tag = data.tags.find((t) => t.id === selected);
	const names = new Map(data.tags.map((t) => [t.id, t.name]));
	const count = data.categories.reduce(
		(total, category) => total + category.items.length,
		0,
	);
	const term = normalize(query.trim());
	const filtering = !!tag || !!term || !!account;
	const groups = filtering
		? data.categories
				.map((group) => {
					const items = group.items.filter(
						(item) =>
							(!tag || item.tagIds.includes(tag.id)) &&
							(!account || item.account === account) &&
							(!term ||
								normalize(
									[
										group.name,
										item.account,
										item.type,
										item.mainTag,
										...item.tagIds.map((id) => names.get(id)),
										item.amount,
										money(item.amount, 'CZK', 2),
										item.settled,
										item.transaction,
									].join(' '),
								).includes(term)),
					);
					return {
						name: group.name,
						items,
						amount: items.reduce((sum, item) => sum + item.amount, 0),
					};
				})
				.filter((group) => group.items.length)
				.sort((a, b) => a.amount - b.amount)
		: data.categories;
	const total = filtering
		? groups.reduce((sum, g) => sum + g.amount, 0)
		: data.total;
	const series = (values: number[], extra: number[]) =>
		values.map((n, i) => n + (investments ? extra[i]! : 0));
	return (
		<>
			<div className="grid grid-cols-3 gap-3">
				<Metric
					featured
					label="Výdaje bez investic"
					icon={ShoppingBag}
					value={money(data.excludingInvestments)}
					caption="Běžné výdaje"
				/>
				<Metric
					label="Investice"
					icon={TrendingUp}
					iconColor="bg-positive/10 text-positive"
					value={money(data.investments)}
					caption={
						data.total
							? percent((data.investments / data.total) * 100, false, 1) +
								' z výdajů'
							: '—'
					}
				/>
				<Metric
					label="Výdaje celkem"
					icon={ReceiptText}
					value={money(data.total)}
					caption={'Počet plateb · ' + count}
				/>
			</div>
			{trend && (
				<div className="grid gap-4 min-[1190px]:grid-cols-[1.65fr_1fr]">
					<FinanceTrend
						year={data.year}
						month={data.month}
						count={trend.months}
						current={series(trend.current, trend.investments)}
						previous={series(trend.previous, trend.previousInvestments)}
						expenses
						actions={
							<label className="flex items-center gap-2 text-xs">
								<input
									type="checkbox"
									className="accent-primary"
									checked={investments}
									onChange={(event) => include(event.target.checked)}
								/>
								Včetně investic
							</label>
						}
					/>
					<Panel
						title="Změny kategorií"
						caption={'Oproti stejnému období ' + (data.year - 1)}
					>
						<div className="max-h-64 divide-y overflow-y-auto">
							{[...trend.categories]
								.sort((a, b) => Math.abs(b.change) - Math.abs(a.change))
								.map((row, i) => (
									<div
										key={i}
										className="flex items-center justify-between gap-2 py-2 text-sm tabular-nums"
									>
										<div>
											{row.name}
											<p className="text-xs text-muted-foreground">
												{money(row.amount)}
											</p>
										</div>
										<div
											className={
												row.change > 0
													? 'text-negative'
													: row.change < 0
														? 'text-positive'
														: 'text-muted-foreground'
											}
										>
											{change(row.change)}
											<p className="text-right text-xs">
												{percent(row.relativeChange, true, 1)}
											</p>
										</div>
									</div>
								))}
							{!trend.categories.length && (
								<Empty>Bez výdajů v obou obdobích.</Empty>
							)}
						</div>
					</Panel>
				</div>
			)}
			<div className="grid items-start gap-4 min-[1140px]:grid-cols-[minmax(0,1.9fr)_minmax(0,1fr)]">
				<Panel
					title="Výdaje podle kategorií"
					caption={
						filtering
							? [tag?.name, money(total, 'CZK', 2)].filter(Boolean).join(' · ')
							: undefined
					}
					actions={
						filtering && (
							<Button
								variant="outline"
								size="sm"
								onClick={() => {
									setSelected(null);
									setAccount('');
									setQuery('');
								}}
							>
								Zrušit filtr
							</Button>
						)
					}
				>
					<div className="mb-2 flex gap-2">
						<input
							type="search"
							aria-label="Hledat v platbách"
							placeholder="Tag, kategorie, částka…"
							className="h-9 min-w-0 flex-1 rounded-lg border px-3 text-sm"
							value={query}
							onChange={(event) => setQuery(event.target.value)}
						/>
						<select
							aria-label="Bankovní účet"
							value={account}
							onChange={(event) => setAccount(event.target.value)}
							className="h-9 max-w-[46%] rounded-lg border bg-card px-2 text-sm"
						>
							<option value="">Všechny účty</option>
							{[...new Set(data.accounts.map((a) => a.name))].map((name) => (
								<option key={name}>{name}</option>
							))}
						</select>
					</div>
					{groups.length ? (
						<div className="divide-y" key={tag?.id ?? 0}>
							{groups.map((group, index) => {
								const share = total ? (group.amount / total) * 100 : 0;
								return (
									<Category
										key={group.name + String(!!term)}
										defaultOpen={!!term}
										group={group}
										names={names}
										share={share}
										color={
											['bg-chart-1', 'bg-chart-2', 'bg-positive', 'bg-chart-3'][
												index % 4
											]!
										}
									/>
								);
							})}
						</div>
					) : (
						<Empty>
							{filtering
								? 'Výběru neodpovídají žádné platby.'
								: 'Za toto období nejsou zaúčtované žádné výdaje.'}
						</Empty>
					)}
				</Panel>
				<div className="grid min-w-0 gap-4 max-[1139px]:grid-cols-2">
					<Panel title="Příjmy za období">
						<dl className="space-y-3">
							<Row label="Na osobní účet" value={money(data.personalIncome)} />
							<Row label="Z práce" value={money(data.workIncome)} />
							<Row
								label="Dividendy dle ex-date"
								value={
									data.dividendIncome === null
										? 'Chybí kurz'
										: money(data.dividendIncome)
								}
							/>
						</dl>
					</Panel>
					{data.accounts.length > 0 && (
						<Panel title="Výdaje podle účtů">
							<dl className="space-y-3">
								{data.accounts.map((item, index) => (
									<Row
										key={index}
										label={item.name}
										value={money(item.amount)}
										account
									/>
								))}
							</dl>
						</Panel>
					)}
					{data.tags.length > 0 && (
						<Panel
							title="Doplňkové tagy"
							description="Výběr filtruje pouze rozpis kategorií. Platba může mít více tagů."
							className="max-[1139px]:col-span-2"
						>
							<div className="grid max-h-80 gap-1 overflow-y-auto">
								{data.tags.map((item) => (
									<button
										type="button"
										key={item.id}
										aria-pressed={item === tag}
										onClick={() => setSelected(item === tag ? null : item.id)}
										className="flex items-center justify-between gap-2 rounded-lg px-2.5 py-2 text-left text-sm hover:bg-muted focus-visible:-outline-offset-2 aria-pressed:bg-accent aria-pressed:text-accent-foreground"
									>
										<span className="[overflow-wrap:anywhere]">
											{item.name}{' '}
											<span className="text-xs text-muted-foreground">
												({item.count})
											</span>
										</span>
										<span className="shrink-0 font-semibold tabular-nums">
											{money(item.amount)}
										</span>
									</button>
								))}
							</div>
						</Panel>
					)}
				</div>
			</div>
		</>
	);
}

function Row({
	label,
	value,
	account,
}: {
	label: string;
	value: string;
	account?: boolean;
}) {
	return (
		<div className="flex items-center justify-between gap-2 text-sm">
			<dt className="flex min-w-0 items-center gap-2 text-muted-foreground [overflow-wrap:anywhere]">
				{account && <Landmark className="size-4 shrink-0" aria-hidden="true" />}
				{label}
			</dt>
			<dd className="shrink-0 font-semibold tabular-nums">{value}</dd>
		</div>
	);
}

function Category({
	defaultOpen,
	group,
	names,
	share,
	color,
}: {
	defaultOpen: boolean;
	group: ExpenseOverview['categories'][number];
	names: Map<number, string>;
	share: number;
	color: string;
}) {
	const [open, setOpen] = useState(defaultOpen);
	return (
		<div>
			<button
				className="flex w-full items-center gap-3 rounded-lg px-1 py-3 text-left hover:bg-muted/50"
				aria-expanded={open}
				onClick={() => setOpen(!open)}
			>
				<ChevronDown
					className={
						'size-4 shrink-0 text-muted-foreground ' +
						(open ? '' : '-rotate-90')
					}
					aria-hidden="true"
				/>
				<span className="min-w-0 flex-1">
					<span className="text-sm font-medium">{group.name}</span>
					<span className="ml-2 text-xs text-muted-foreground">
						({group.items.length})
					</span>
					<span className="mt-2 block h-1.5 overflow-hidden rounded-full bg-muted">
						<span
							className={'block h-full rounded-full ' + color}
							style={{ width: Math.min(100, Math.max(0, share)) + '%' }}
						/>
					</span>
				</span>
				<span className="w-16 text-right text-xs text-muted-foreground tabular-nums">
					{percent(share, false, 1)}
				</span>
				<span className="min-w-28 text-right text-sm font-semibold tabular-nums">
					{money(group.amount, 'CZK', 2)}
				</span>
			</button>
			{open && <Transactions items={group.items} names={names} />}
		</div>
	);
}

function Transactions({
	items,
	names,
}: {
	items: ExpenseItem[];
	names: Map<number, string>;
}) {
	return (
		<div className="mb-3 max-h-96 overflow-auto rounded-lg bg-muted/40">
			<table className="w-full text-left text-xs tabular-nums">
				<thead className="sticky top-0 bg-muted text-muted-foreground">
					<tr>
						<th className="p-2">Zaúčtováno</th>
						<th className="p-2">Typ a účet</th>
						<th className="p-2">Tagy</th>
						<th className="p-2 text-right">Částka</th>
					</tr>
				</thead>
				<tbody className="divide-y">
					{items.map((item, i) => (
						<tr key={i}>
							<td className="p-2 whitespace-nowrap">
								{date(item.settled)}
								{item.transaction && item.transaction !== item.settled && (
									<p className="text-muted-foreground">
										Platba {date(item.transaction)}
									</p>
								)}
							</td>
							<td className="p-2 [overflow-wrap:anywhere]">
								{item.type}
								<p className="text-muted-foreground">{item.account}</p>
							</td>
							<td className="p-2 [overflow-wrap:anywhere]">
								{item.mainTag || '—'}
								<p className="text-muted-foreground">
									{item.tagIds.map((id) => names.get(id)).join(', ')}
								</p>
							</td>
							<td className="p-2 text-right font-medium whitespace-nowrap">
								{money(item.amount, 'CZK', 2)}
							</td>
						</tr>
					))}
				</tbody>
			</table>
		</div>
	);
}
