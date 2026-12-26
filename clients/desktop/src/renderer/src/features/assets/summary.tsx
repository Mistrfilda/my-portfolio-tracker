import { Coins, TrendingDown, TrendingUp, Wallet } from 'lucide-react';
import type { ReactNode } from 'react';
import type { PortfolioAmounts } from '../../../../shared/dashboard';
import { change, money, percent, tint, tone } from '../dashboard/format';
import { Metric } from '../dashboard/totals';

export function AssetTotals({
	total,
	count,
	closed = false,
	unpriced = false,
}: {
	total: PortfolioAmounts;
	count: number;
	closed?: boolean;
	unpriced?: boolean;
}) {
	const { profit, investedAmount, profitPercent, currentValue } = total;
	return (
		<>
			{unpriced && (
				<p
					role="status"
					className="rounded-lg border border-warning/30 bg-warning/5 px-4 py-3 text-sm"
				>
					U některých kryptoměn chybí cena. Do doplnění cen nelze určit celkovou
					hodnotu ani výsledek.
				</p>
			)}
			<div className="grid grid-cols-3 gap-3 xl:gap-4">
				<Metric
					label={closed ? 'Získáno prodejem' : 'Aktuální hodnota'}
					icon={Wallet}
					value={unpriced ? '—' : money(currentValue)}
					caption={(closed ? 'Počet prodejů · ' : 'Počet pozic · ') + count}
				/>
				<Metric
					label={closed ? 'Pořizovací náklady' : 'Investováno'}
					icon={Coins}
					value={money(investedAmount)}
					caption={closed ? 'V přepočtu na koruny' : 'Celkem za všechny pozice'}
					iconColor="bg-chart-2/10 text-chart-2"
				/>
				<Metric
					label={closed ? 'Realizovaný výsledek' : 'Zisk / ztráta'}
					icon={!unpriced && profit < 0 ? TrendingDown : TrendingUp}
					value={unpriced ? '—' : change(profit)}
					color={tone(unpriced ? null : profit)}
					iconColor={tint(unpriced ? null : profit)}
					caption={
						unpriced || !investedAmount
							? 'Výnos není k dispozici'
							: 'Výnos ' + percent(profitPercent)
					}
				/>
			</div>
		</>
	);
}

export function Figures({ items }: { items: [string, ReactNode][] }) {
	return (
		<dl className="grid grid-cols-2 gap-3 rounded-xl bg-muted/50 px-4 py-3 tabular-nums lg:grid-cols-4">
			{items.map(([label, value]) => (
				<div key={label} className="min-w-0">
					<dt className="text-xs text-muted-foreground">{label}</dt>
					<dd className="mt-1 text-sm font-semibold [overflow-wrap:anywhere]">
						{value}
					</dd>
				</div>
			))}
		</dl>
	);
}
