import { ArrowRight, Bitcoin, Wallet } from 'lucide-react';
import { Link } from 'react-router';
import type {
	Currency,
	DashboardSummary,
	PortfolioAmounts,
} from '../../../../shared/dashboard';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { change, date, money, percent, tone } from './format';
import { StockMovers } from './market';
import { Empty, Panel } from './section';

const colors: Record<Currency, string> = {
	USD: 'bg-chart-1',
	CZK: 'bg-positive',
	EUR: 'bg-chart-2',
	GBP: 'bg-chart-3',
	PLN: 'bg-muted-foreground',
	NOK: 'bg-negative',
};

function Allocation({
	items,
}: {
	items: { name: string; value: number; color: string }[];
}) {
	if (!items.some(({ value }) => value > 0)) return null;
	return (
		<div className="space-y-3">
			<div
				aria-hidden="true"
				className="flex h-2.5 gap-0.5 overflow-hidden rounded-full bg-muted"
			>
				{items.map(
					({ name, value, color }) =>
						value > 0 && (
							<span
								key={name}
								title={name + ' · ' + money(value)}
								className={color}
								style={{ flexGrow: value }}
							/>
						),
				)}
			</div>
			<dl className="flex flex-wrap gap-x-6 gap-y-2 text-xs">
				{items.map(({ name, value, color }) => (
					<div key={name} className="flex items-center gap-2">
						<dt className="flex items-center gap-1.5 text-muted-foreground">
							<span className={cn('size-2 rounded-full', color)} />
							{name}
						</dt>
						<dd className="font-semibold tabular-nums">{money(value)}</dd>
					</div>
				))}
			</dl>
		</div>
	);
}

function Amount({
	label,
	value,
	profit = false,
	caption,
}: {
	label: string;
	value: number;
	profit?: boolean;
	caption?: string;
}) {
	return (
		<div className="min-w-0 px-4 first:pl-0 last:pr-0">
			<dt className="text-xs font-medium text-muted-foreground">{label}</dt>
			<dd
				className={cn(
					'mt-1 text-base font-semibold tracking-tight xl:text-xl',
					profit && tone(value),
				)}
			>
				{profit ? change(value) : money(value)}
			</dd>
			{caption && (
				<dd
					className={cn(
						'mt-1 text-xs',
						profit ? tone(value) : 'text-muted-foreground',
					)}
				>
					{caption}
				</dd>
			)}
		</div>
	);
}

function AssetAmounts({
	amounts,
	stocks,
}: {
	amounts: PortfolioAmounts;
	stocks?: DashboardSummary['stocks'];
}) {
	return (
		<dl
			className={cn(
				'grid divide-x tabular-nums',
				stocks ? 'grid-cols-4' : 'grid-cols-3',
			)}
		>
			<Amount label="Hodnota" value={amounts.currentValue} />
			<Amount
				label="Investováno"
				value={amounts.investedAmount}
				caption={stocks && 'V otevřených pozicích'}
			/>
			<Amount
				label={
					stocks
						? 'Otevřené pozice'
						: amounts.profit < 0
							? 'Nerealizovaná ztráta'
							: 'Nerealizovaný zisk'
				}
				value={amounts.profit}
				profit
				caption={percent(amounts.profitPercent)}
			/>
			{stocks && (
				<Amount
					label="Uzavřené pozice"
					value={stocks.closedPositionsProfitIncludingDividends}
					profit
					caption="Včetně dividend"
				/>
			)}
		</dl>
	);
}

export function PortfolioSummary({ summary }: { summary: DashboardSummary }) {
	const { total, stocks, performance } = summary;
	const assets = [
		{ name: 'Akcie', value: stocks.amounts.currentValue, color: 'bg-chart-1' },
		{ name: 'Portu', value: summary.portu.currentValue, color: 'bg-positive' },
		{ name: 'Krypto', value: summary.crypto.currentValue, color: 'bg-chart-3' },
	];
	const share = (value: number) =>
		total.currentValue > 0
			? percent((value / total.currentValue) * 100, false) + ' portfolia'
			: undefined;
	const currencies = stocks.byTradingCurrency
		.filter((item) => item.currentValue > 0)
		.sort((a, b) => b.currentValue - a.currentValue);
	return (
		<>
			<Panel
				title="Výnosy od začátku"
				collapsible
				caption={
					performance?.from && performance.to
						? date(performance.from) + ' – ' + date(performance.to)
						: undefined
				}
			>
				{performance ? (
					<dl className="grid grid-cols-4 divide-x">
						{[
							{
								label: 'TWR',
								value: performance.timeWeightedReturnPercent,
								detail: 'Bez vlivu vkladů a výběrů',
							},
							{
								label: 'TWR ročně',
								value: performance.annualizedTimeWeightedReturnPercent,
								detail: 'Přepočet TWR na rok',
							},
							{
								label: 'MWR',
								value: performance.moneyWeightedReturnPercent,
								detail: 'Zohledňuje peněžní toky',
							},
							{
								label: 'XIRR',
								value: performance.xirrPercent,
								detail: 'Roční výnos podle načasování toků',
							},
						].map(({ label, value, detail }) => (
							<div key={label} className="px-4 first:pl-0 last:pr-0">
								<dt className="text-xs font-medium text-muted-foreground">
									{label}
								</dt>
								<dd
									className={cn(
										'mt-1 text-xl font-semibold tabular-nums',
										tone(value),
									)}
								>
									{percent(value)}
								</dd>
								<dd className="mt-1 text-xs leading-5 text-muted-foreground">
									{value === null ? 'Nedostatek dat pro výpočet' : detail}
								</dd>
							</div>
						))}
					</dl>
				) : (
					<Empty>
						Pro výpočet výkonnosti zatím není dostatek historických statistik.
					</Empty>
				)}
			</Panel>
			<Panel title="Složení portfolia" collapsible>
				{total.currentValue === 0 && total.investedAmount === 0 ? (
					<Empty>
						V portfoliu zatím nejsou žádné otevřené investice. Po jejich přidání
						ve webové aplikaci zde uvidíte přehled.
					</Empty>
				) : (
					<Allocation items={assets} />
				)}
			</Panel>
			<Panel
				title="Akcie"
				caption={share(stocks.amounts.currentValue)}
				collapsible
				actions={
					<>
						<Button variant="ghost" size="sm" asChild className="text-primary">
							<Link to="/stocks">
								Otevřené pozice <ArrowRight aria-hidden="true" />
							</Link>
						</Button>
						<Button variant="ghost" size="sm" asChild className="text-primary">
							<Link to="/stocks/closed">
								Uzavřené pozice <ArrowRight aria-hidden="true" />
							</Link>
						</Button>
					</>
				}
			>
				<AssetAmounts amounts={stocks.amounts} stocks={stocks} />
				{currencies.length > 0 && (
					<div className="mt-5">
						<p className="mb-2 text-xs text-muted-foreground">
							Akcie podle obchodní měny
						</p>
						<Allocation
							items={currencies.map(({ currency, currentValue }) => ({
								name: currency,
								value: currentValue,
								color: colors[currency],
							}))}
						/>
					</div>
				)}
				<StockMovers movers={summary.stockMovers} />
			</Panel>
			<div className="grid items-start gap-4 min-[1380px]:grid-cols-2">
				{[
					{
						name: 'Portu',
						amounts: summary.portu,
						icon: Wallet,
						to: '/portu',
						link: 'Detail Portu',
					},
					{
						name: 'Krypto',
						amounts: summary.crypto,
						icon: Bitcoin,
						to: '/crypto',
						link: 'Detail krypta',
					},
				].map(({ name, amounts, icon: Icon, to, link }) => (
					<Panel
						key={name}
						title={name}
						caption={share(amounts.currentValue)}
						collapsible
						actions={
							<Button asChild variant="outline" size="sm">
								<Link to={to}>
									<Icon
										className={cn(
											'size-4',
											name === 'Portu' ? 'text-positive' : 'text-warning',
										)}
										aria-hidden="true"
									/>
									{link}
								</Link>
							</Button>
						}
					>
						<AssetAmounts amounts={amounts} />
					</Panel>
				))}
			</div>
		</>
	);
}
