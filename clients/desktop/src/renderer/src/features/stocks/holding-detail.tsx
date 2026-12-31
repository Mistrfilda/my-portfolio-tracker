import { useState } from 'react';
import { cn } from '@/lib/utils';
import type {
	StockHolding,
	StockPurchasePosition,
} from '../../../../shared/stocks';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { date, dateTime, money, percent, tone } from '../dashboard/format';
import { Panel } from '../dashboard/section';
import { ResearchButton } from '../research/research-dialog';

export function HoldingDetail({
	holding,
	disabled,
	onSale,
}: {
	holding: StockHolding;
	disabled: boolean;
	onSale: (position: StockPurchasePosition) => void;
}) {
	const { stock, amounts, brokerAmounts, dividends } = holding;
	const [pinned, pin] = useState<string | null>(null);
	const [hover, preview] = useState<string | null>(null);
	const selected = holding.positions.find((p) => p.id === (hover ?? pinned));
	const prices = [
		stock.currentPrice,
		...holding.positions.map((p) => p.purchasePrice),
	];
	const min = Math.min(...prices),
		max = Math.max(...prices);
	const offset = (price: number) =>
		max === min ? 50 : 3 + ((price - min) / (max - min)) * 94;
	// Keep adjacent or identical purchase prices independently selectable.
	const lanes: number[] = [];
	const markers = [...holding.positions]
		.sort((a, b) => a.purchasePrice - b.purchasePrice)
		.map((position) => {
			const left = offset(position.purchasePrice);
			const free = lanes.findIndex((previous) => left - previous >= 4);
			const lane = free === -1 ? lanes.length : free;
			lanes[lane] = left;
			return { position, left, lane };
		});
	const toggle = (id: string) => pin(pinned === id ? null : id);
	const metrics = [
		{
			label: 'Počet akcií',
			value: holding.pieces.toLocaleString('cs-CZ') + ' ks',
		},
		{
			label: 'Průměrná nákupní cena',
			value: money(holding.averagePurchasePrice, stock.currency, 2),
		},
		{
			label: 'Investováno · ' + stock.currency,
			value: money(amounts.investedAmount, stock.currency, 2),
		},
		{
			label: 'Aktuální hodnota · ' + stock.currency,
			value: money(amounts.currentValue, stock.currency, 2),
		},
	];
	return (
		<Panel
			title={'Pozice · ' + stock.name}
			actions={<ResearchButton stock={stock} />}
			description={`${stock.ticker} · ${stock.exchange} · ${holding.positions.length} otevřených pozic`}
		>
			<div
				className="space-y-6"
				onKeyDown={(event) => {
					if (event.key === 'Escape') {
						pin(null);
						preview(null);
					}
				}}
			>
				<div className="flex flex-wrap items-center justify-between gap-3">
					<Badge variant="secondary" className="text-primary">
						Cena akcie: {money(stock.currentPrice, stock.currency, 2)}
					</Badge>
					<p className="text-xs text-muted-foreground">
						{stock.priceUpdatedAt
							? 'Cena aktualizována ' + dateTime(stock.priceUpdatedAt)
							: 'Cena zatím nebyla aktualizována'}
					</p>
				</div>
				<dl className="grid grid-cols-2 gap-4 xl:grid-cols-4">
					{metrics.map((metric) => (
						<div key={metric.label} className="rounded-lg bg-muted/50 p-3">
							<dt className="text-xs text-muted-foreground">{metric.label}</dt>
							<dd className="mt-2 text-lg font-semibold tabular-nums">
								{metric.value}
							</dd>
						</div>
					))}
				</dl>
				<div className="rounded-xl border p-4 text-xs tabular-nums">
					<div className="flex flex-wrap justify-between gap-2">
						<strong>Cena za akcii</strong>
						<span className="text-muted-foreground">
							Svislá čára · aktuální cena
						</span>
					</div>
					<div
						className="relative my-3"
						style={{ height: Math.max(1, lanes.length) * 22 }}
					>
						<div className="absolute inset-x-0 top-1/2 h-2 -translate-y-1/2 rounded-full bg-muted" />
						<span
							className="absolute inset-y-0 border-l-2 border-foreground"
							style={{ left: offset(stock.currentPrice) + '%' }}
						/>
						{markers.map(({ position: p, left, lane }) => (
							<button
								type="button"
								key={p.id}
								style={{ left: left + '%', top: 11 + lane * 22 }}
								className={cn(
									'absolute size-4 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-card bg-chart-1 hover:z-10 focus:z-10',
									selected === p && 'z-10 ring-2 ring-primary',
								)}
								aria-pressed={pinned === p.id}
								aria-label={
									'Nákup za ' +
									money(p.purchasePrice, stock.currency, 2) +
									' · ' +
									date(p.orderDate)
								}
								onMouseEnter={() => preview(p.id)}
								onMouseLeave={() => preview(null)}
								onClick={() => toggle(p.id)}
							/>
						))}
					</div>
					<div className="flex flex-wrap justify-between gap-2">
						<span>{money(min, stock.currency, 2)}</span>
						<span className="font-medium text-primary" aria-live="polite">
							{selected
								? date(selected.orderDate) +
									' · ' +
									selected.pieces +
									' ks × ' +
									money(selected.purchasePrice, stock.currency, 2)
								: 'Vyberte nákup na ose nebo v tabulce'}
						</span>
						<span>{money(max, stock.currency, 2)}</span>
					</div>
				</div>
				<div className="overflow-x-auto rounded-lg border">
					<table className="w-full min-w-[680px] text-sm">
						<caption className="sr-only">
							Jednotlivé nákupy {stock.name}
						</caption>
						<thead className="bg-muted/50 text-xs text-muted-foreground">
							<tr>
								<th scope="col" className="px-4 py-3 text-left">
									Datum nákupu
								</th>
								<th scope="col" className="px-4 py-3 text-right">
									Kusy
								</th>
								<th scope="col" className="px-4 py-3 text-right">
									Cena za kus
								</th>
								<th scope="col" className="px-4 py-3 text-right">
									Investováno u brokera
								</th>
								<th scope="col" className="px-4 py-3 text-right">
									Hodnota / zisk · {stock.currency}
								</th>
								<th scope="col">
									<span className="sr-only">Akce</span>
								</th>
							</tr>
						</thead>
						<tbody className="divide-y">
							{holding.positions.map((position) => (
								<tr
									key={position.id}
									className={cn(
										'cursor-pointer',
										selected === position && 'bg-accent',
									)}
									aria-selected={selected === position}
									onMouseEnter={() => preview(position.id)}
									onMouseLeave={() => preview(null)}
									onClick={(e) => {
										if (!(e.target as HTMLElement).closest('button'))
											toggle(position.id);
									}}
								>
									<td className="whitespace-nowrap px-4 py-3">
										<button
											type="button"
											aria-pressed={pinned === position.id}
											className="hover:underline"
											onClick={() => toggle(position.id)}
										>
											{date(position.orderDate)}
										</button>
										{position.brokerName && (
											<div className="text-xs text-muted-foreground">
												{position.brokerName}
											</div>
										)}
									</td>
									<td className="px-4 py-3 text-right tabular-nums">
										{position.pieces.toLocaleString('cs-CZ')}
									</td>
									<td className="whitespace-nowrap px-4 py-3 text-right tabular-nums">
										{money(position.purchasePrice, stock.currency, 2)}
									</td>
									<td className="whitespace-nowrap px-4 py-3 text-right tabular-nums">
										{money(
											position.brokerCost.amount,
											position.brokerCost.currency,
											2,
										)}
									</td>
									<td className="whitespace-nowrap px-4 py-3 text-right tabular-nums">
										<p className="font-medium">
											{money(position.amounts.currentValue, stock.currency, 2)}
										</p>
										<p
											className={
												'mt-1 text-xs ' + tone(position.amounts.profit)
											}
										>
											{money(position.amounts.profit, stock.currency, 2)} ·{' '}
											{percent(position.amounts.profitPercent)}
										</p>
									</td>
									<td className="pr-3 text-right">
										<Button
											variant="outline"
											size="sm"
											disabled={disabled}
											onClick={() => onSale(position)}
											aria-label={
												'Uzavřít pozici ' +
												stock.ticker +
												' · ' +
												date(position.orderDate) +
												' · ' +
												position.pieces +
												' ks'
											}
										>
											Uzavřít
										</Button>
									</td>
								</tr>
							))}
						</tbody>
					</table>
				</div>
				<div className="grid gap-4 xl:grid-cols-2">
					<div className="rounded-lg border p-4">
						<h3 className="text-sm font-medium">
							Zisk / ztráta otevřených pozic
						</h3>
						<dl className="mt-4 space-y-3 text-sm">
							<div className="flex flex-wrap justify-between gap-2">
								<dt className="text-muted-foreground">
									Obchodní měna · {stock.currency}
								</dt>
								<dd
									className={'font-medium tabular-nums ' + tone(amounts.profit)}
								>
									{money(amounts.profit, stock.currency, 2)} ·{' '}
									{percent(amounts.profitPercent)}
								</dd>
							</div>
							<div className="flex flex-wrap justify-between gap-2">
								<dt className="text-muted-foreground">
									Měna brokera · {holding.brokerCurrency}
								</dt>
								<dd
									className={
										'font-medium tabular-nums ' + tone(brokerAmounts.profit)
									}
								>
									{money(brokerAmounts.profit, holding.brokerCurrency, 2)} ·{' '}
									{percent(brokerAmounts.profitPercent)}
								</dd>
							</div>
							<div className="flex flex-wrap justify-between gap-2 border-t pt-3">
								<dt className="text-muted-foreground">Hodnota v CZK</dt>
								<dd className="font-medium tabular-nums">
									{money(holding.currentValueCzk)}
								</dd>
							</div>
						</dl>
					</div>
					<div className="rounded-lg border border-primary/20 bg-primary/5 p-4">
						<h3 className="text-sm font-medium">
							Dividendový výnos před zdaněním
						</h3>
						<dl className="mt-4 space-y-3 text-sm">
							<div className="flex justify-between gap-2">
								<dt className="text-muted-foreground">K aktuální ceně</dt>
								<dd className="font-semibold tabular-nums text-primary">
									{percent(dividends.yieldOnPricePercent, false)}
								</dd>
							</div>
							<div className="flex justify-between gap-2">
								<dt className="text-muted-foreground">
									K průměrné nákupní ceně
								</dt>
								<dd className="font-semibold tabular-nums text-primary">
									{percent(dividends.yieldOnCostPercent, false)}
								</dd>
							</div>
							<div className="flex justify-between gap-2 border-t pt-3">
								<dt className="text-muted-foreground">Dividenda na akcii</dt>
								<dd className="font-medium tabular-nums">
									{money(dividends.grossPerShare, stock.currency, 2)}
								</dd>
							</div>
						</dl>
						<p className="mt-4 text-xs leading-5 text-muted-foreground">
							Události s ex-datem od {date(dividends.fromDate)}, včetně
							oznámených budoucích dividend. Výnos není předpověď.
						</p>
					</div>
				</div>
			</div>
		</Panel>
	);
}
