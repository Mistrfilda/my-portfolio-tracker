import { useState } from 'react';
import {
	ArrowDown,
	ArrowUp,
	ArrowUpDown,
	Check,
	ChevronDown,
	Columns3,
	Search,
	X,
} from 'lucide-react';
import { DropdownMenu } from 'radix-ui';
import type { StockHolding } from '../../../../shared/stocks';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { money, percent, tint, tone } from '../dashboard/format';
import { Empty } from '../dashboard/section';
import {
	stockColumns,
	stockSortOptions,
	type StockColumn,
	type StockSort,
} from './filter';
import { yieldHeatmap } from './yield-heatmap';

const columns = Object.keys(stockColumns) as StockColumn[];
const storageKey = 'portfolio:stock-table-appearance';
const bands = [
	{ label: 'Velmi nízký', color: 'bg-warning/30 text-warning' },
	{ label: 'Nižší', color: 'bg-warning/10 text-warning' },
	{ label: 'Střední', color: 'bg-primary/15 text-primary' },
	{ label: 'Vyšší', color: 'bg-positive/15 text-positive' },
	{ label: 'Velmi vysoký', color: 'bg-positive/30 text-positive font-bold' },
];

interface Appearance {
	hidden: StockColumn[];
	colors: boolean;
}

function readAppearance(): Appearance {
	try {
		const stored = JSON.parse(
			localStorage.getItem(storageKey) ?? '{}',
		) as Partial<Appearance>;
		const hidden = columns.filter(
			(key) => Array.isArray(stored.hidden) && stored.hidden.includes(key),
		);
		return {
			hidden: hidden.length === columns.length ? [] : hidden,
			colors: stored.colors !== false,
		};
	} catch {
		return { hidden: [], colors: true };
	}
}

function ColumnMenu({
	appearance,
	onChange,
}: {
	appearance: Appearance;
	onChange: (next: Appearance) => void;
}) {
	const { hidden, colors } = appearance;
	const count = columns.length - hidden.length;
	const itemClass =
		'flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-sm outline-none data-highlighted:bg-accent data-disabled:opacity-50';
	function update(next: Appearance) {
		onChange(next);
		try {
			localStorage.setItem(storageKey, JSON.stringify(next));
		} catch {
			// Appearance still applies to this view without persistent storage.
		}
	}
	return (
		<DropdownMenu.Root>
			<DropdownMenu.Trigger asChild>
				<Button variant="outline" className="max-lg:text-xs">
					<Columns3 aria-hidden="true" className="hidden lg:block" />
					Sloupce ({count}) <ChevronDown aria-hidden="true" />
				</Button>
			</DropdownMenu.Trigger>
			<DropdownMenu.Portal>
				<DropdownMenu.Content
					align="end"
					sideOffset={6}
					className="z-40 max-h-[var(--radix-dropdown-menu-content-available-height)] w-64 overflow-auto rounded-xl border bg-card p-2 text-card-foreground shadow-lg"
				>
					{columns.map((key) => (
						<DropdownMenu.CheckboxItem
							key={key}
							className={itemClass}
							checked={!hidden.includes(key)}
							disabled={count === 1 && !hidden.includes(key)}
							onSelect={(event) => event.preventDefault()}
							onCheckedChange={(checked) =>
								update({
									colors,
									hidden: checked
										? hidden.filter((item) => item !== key)
										: [...hidden, key],
								})
							}
						>
							<span className="size-4">
								<DropdownMenu.ItemIndicator>
									<Check className="size-4 text-primary" />
								</DropdownMenu.ItemIndicator>
							</span>
							{key === 'yield' || key === 'costYield'
								? 'Výnos · '
								: key === 'profit' || key === 'amount'
									? 'Zisk · '
									: ''}
							{stockColumns[key]}
						</DropdownMenu.CheckboxItem>
					))}
					<DropdownMenu.Item
						className={cn(
							itemClass,
							'mt-1 justify-center bg-accent font-medium text-primary',
						)}
						onSelect={() => update({ colors, hidden: [] })}
					>
						Obnovit všechny sloupce
					</DropdownMenu.Item>
					<DropdownMenu.Separator className="my-2 border-t" />
					<DropdownMenu.CheckboxItem
						className={itemClass}
						checked={colors}
						onCheckedChange={(checked) => update({ hidden, colors: checked })}
					>
						<span className="size-4">
							<DropdownMenu.ItemIndicator>
								<Check className="size-4 text-primary" />
							</DropdownMenu.ItemIndicator>
						</span>
						Barvy dividendových výnosů
					</DropdownMenu.CheckboxItem>
				</DropdownMenu.Content>
			</DropdownMenu.Portal>
		</DropdownMenu.Root>
	);
}

interface Props {
	items: StockHolding[];
	filtered: StockHolding[];
	query: string;
	setQuery: (value: string) => void;
	currency: string;
	setCurrency: (value: string) => void;
	sort: StockSort;
	setSort: (value: StockSort) => void;
	selected?: StockHolding;
	onSelect: (holding: StockHolding) => void;
}

export function HoldingsTable({
	items,
	filtered,
	query,
	setQuery,
	currency,
	setCurrency,
	sort,
	setSort,
	selected,
	onSelect,
}: Props) {
	const [appearance, setAppearance] = useState(readAppearance);
	const currencies = [
		...new Set(items.map((item) => item.stock.currency)),
	].sort();
	const visible = columns.filter(
		(column) => !appearance.hidden.includes(column),
	);
	const base = visible.filter(
		(column) => !['yield', 'costYield', 'profit', 'amount'].includes(column),
	);
	const yields = visible.filter(
		(column) => column === 'yield' || column === 'costYield',
	);
	const profits = visible.filter(
		(column) => column === 'profit' || column === 'amount',
	);
	const groups = yields.length + profits.length > 0;
	const level = yieldHeatmap(items);
	function header(column: StockColumn, rows = 1) {
		const sorted = sort.startsWith(column + '-');
		const ascending = sort.endsWith('-asc');
		const Icon = !sorted ? ArrowUpDown : ascending ? ArrowUp : ArrowDown;
		const next = sorted
			? !ascending
			: column === 'name' || column === 'exchange';
		return (
			<th
				key={column}
				scope="col"
				rowSpan={rows}
				aria-sort={!sorted ? 'none' : ascending ? 'ascending' : 'descending'}
				className={cn(
					'border-b bg-muted px-1.5 py-2',
					column === 'name' && 'sticky left-0 z-10 border-r pl-3 text-left',
				)}
			>
				<button
					className={cn(
						'group inline-flex items-center gap-1 hover:text-primary',
						sorted && 'text-primary',
					)}
					onClick={() => setSort(`${column}-${next ? 'asc' : 'desc'}`)}
				>
					{stockColumns[column]}
					<Icon
						className={cn(
							'size-3',
							!sorted && 'opacity-40 group-hover:opacity-100',
						)}
						aria-hidden="true"
					/>
				</button>
			</th>
		);
	}

	function cell(column: StockColumn, item: StockHolding) {
		const { stock, dividends, brokerAmounts } = item;
		switch (column) {
			case 'name':
				return (
					<button
						className="block max-w-48 text-left font-semibold text-primary hover:underline"
						onClick={() => onSelect(item)}
					>
						<span className="block truncate" title={stock.name}>
							{stock.name}
						</span>
						<span className="mt-0.5 block text-xs font-medium text-muted-foreground">
							{stock.ticker}
						</span>
					</button>
				);
			case 'exchange':
				return <span className="text-muted-foreground">{stock.exchange}</span>;
			case 'price':
				return money(stock.currentPrice, stock.currency, 2);
			case 'pieces':
				return item.pieces.toLocaleString('cs-CZ');
			case 'value':
				return (
					<strong className="font-semibold">
						{money(item.currentValueCzk)}
					</strong>
				);
			case 'weight':
				return (
					<>
						{percent(item.portfolioSharePercent, false)}
						<div
							aria-hidden="true"
							className="mt-1 h-1 overflow-hidden rounded-full bg-muted"
						>
							<div
								className="h-full rounded-full bg-chart-1"
								style={{ width: item.portfolioSharePercent + '%' }}
							/>
						</div>
					</>
				);
			case 'yield':
			case 'costYield': {
				const value =
					column === 'yield'
						? dividends.yieldOnPricePercent
						: dividends.yieldOnCostPercent;
				const band = appearance.colors ? bands[level(value) ?? -1] : undefined;
				return (
					<span
						className={cn(
							'block rounded-md px-2 py-1',
							band && 'font-semibold',
							band?.color,
						)}
						title={band && band.label + ' výnos v rámci otevřených pozic'}
					>
						{percent(value, false)}
					</span>
				);
			}
			case 'profit':
				return (
					<span
						className={cn(
							'rounded-md px-2 py-1 font-semibold',
							tint(brokerAmounts.profitPercent),
						)}
					>
						{percent(brokerAmounts.profitPercent)}
					</span>
				);
			case 'amount':
				return (
					<span className={cn('font-medium', tone(brokerAmounts.profit))}>
						{money(brokerAmounts.profit, item.brokerCurrency, 2)}
					</span>
				);
		}
	}

	return (
		<Card className="gap-0 overflow-hidden rounded-2xl py-0">
			<div className="flex flex-wrap items-center gap-2 border-b p-4">
				<div className="relative min-w-36 flex-1">
					<Search
						className="pointer-events-none absolute top-2.5 left-3 size-4 text-muted-foreground"
						aria-hidden="true"
					/>
					<input
						type="search"
						aria-label="Hledat akcii podle názvu nebo tickeru"
						placeholder="Název nebo ticker…"
						value={query}
						onChange={(event) => setQuery(event.target.value)}
						className="h-9 w-full rounded-md border bg-card pr-3 pl-9 text-xs lg:text-sm"
					/>
				</div>
				<select
					aria-label="Obchodní měna"
					value={currency}
					onChange={(event) => setCurrency(event.target.value)}
					className="h-9 rounded-md border bg-card px-2 text-xs lg:px-3 lg:text-sm"
				>
					<option value="">Všechny měny</option>
					{currencies.map((code) => (
						<option key={code}>{code}</option>
					))}
				</select>
				<select
					aria-label="Řazení akcií"
					value={sort}
					onChange={(event) => setSort(event.target.value as StockSort)}
					className="h-9 max-w-44 rounded-md border bg-card px-2 text-xs lg:max-w-52 lg:px-3 lg:text-sm"
				>
					{Object.entries(stockSortOptions).map(([key, title]) => (
						<option key={key} value={key}>
							{title}
						</option>
					))}
				</select>
				<ColumnMenu appearance={appearance} onChange={setAppearance} />
			</div>
			{filtered.length === 0 ? (
				<div className="p-5">
					<Empty>Zadanému hledání neodpovídá žádná akcie.</Empty>
				</div>
			) : (
				<div className="max-h-[55vh] scroll-pr-12 overflow-auto">
					<table className="w-full whitespace-nowrap text-right text-[13px] tabular-nums">
						<caption className="sr-only">Přehled držených akcií</caption>
						<thead className="sticky top-0 z-20 bg-muted text-xs text-muted-foreground">
							<tr>
								{base.map((column) => header(column, groups ? 2 : 1))}
								{yields.length > 0 && (
									<th
										scope="colgroup"
										colSpan={yields.length}
										className="border-b border-l bg-accent px-2 py-1.5 text-center text-accent-foreground"
									>
										Výnos dividend · 365 dní
									</th>
								)}
								{profits.length > 0 && (
									<th
										scope="colgroup"
										colSpan={profits.length}
										className="border-b border-l bg-accent px-2 py-1.5 text-center text-accent-foreground"
									>
										Zisk v měně brokera
									</th>
								)}
								<th
									rowSpan={groups ? 2 : 1}
									scope="col"
									className="sticky right-0 border-b bg-muted shadow-[-1px_0_var(--border)]"
								>
									<span className="sr-only">Pozice</span>
								</th>
							</tr>
							{groups && (
								<tr>
									{[...yields, ...profits].map((column) => header(column))}
								</tr>
							)}
						</thead>
						<tbody className="divide-y">
							{filtered.map((item) => {
								const active = item.stock.id === selected?.stock.id;
								return (
									<tr
										key={item.stock.id}
										className={cn(
											'group hover:bg-muted/50',
											active && 'bg-primary/5',
										)}
									>
										{visible.map((column) => (
											<td
												key={column}
												className={cn(
													'px-1.5 py-2',
													column === 'name' &&
														'sticky left-0 z-10 border-r bg-card pl-3 group-hover:bg-muted',
													column === 'name' && active && 'bg-accent',
													(column === yields[0] || column === profits[0]) &&
														'border-l',
												)}
											>
												{cell(column, item)}
											</td>
										))}
										<td
											className={cn(
												'sticky right-0 bg-card px-1 shadow-[-1px_0_var(--border)] group-hover:bg-muted',
												active && 'bg-accent text-primary',
											)}
										>
											<Button
												variant="ghost"
												size="icon-sm"
												aria-label={'Zobrazit pozice ' + item.stock.name}
												aria-pressed={active}
												aria-controls="holding-detail"
												onClick={() => onSelect(item)}
											>
												<ChevronDown aria-hidden="true" />
											</Button>
										</td>
									</tr>
								);
							})}
						</tbody>
					</table>
				</div>
			)}
			<div className="flex flex-wrap items-center justify-between gap-2 border-t px-4 py-3 text-xs text-muted-foreground">
				<div className="flex flex-wrap items-center gap-2">
					<span aria-live="polite">
						Zobrazeno {filtered.length} z {items.length} společností. Váhy platí
						pro celé akciové portfolio.
					</span>
					{(query || currency) && (
						<Button
							variant="ghost"
							size="xs"
							className="text-primary"
							onClick={() => {
								setQuery('');
								setCurrency('');
							}}
						>
							<X aria-hidden="true" />
							Vymazat filtry
						</Button>
					)}
				</div>
				{appearance.colors && yields.length > 0 && (
					<div
						className="flex items-center gap-2"
						title="Kladné výnosy z ceny i nákupu napříč všemi otevřenými pozicemi"
					>
						Nižší výnos{' '}
						<span
							aria-hidden="true"
							className="flex gap-0.5 overflow-hidden rounded"
						>
							{bands.map((band) => (
								<span key={band.label} className={cn('h-3 w-4', band.color)} />
							))}
						</span>{' '}
						Vyšší výnos
					</div>
				)}
			</div>
		</Card>
	);
}
