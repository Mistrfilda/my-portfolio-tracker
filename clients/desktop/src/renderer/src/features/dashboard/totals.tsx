import {
	BriefcaseBusiness,
	ChartNoAxesCombined,
	Coins,
	TrendingDown,
	TrendingUp,
	type LucideIcon,
} from 'lucide-react';
import type { ReactNode } from 'react';
import type {
	DashboardHistory,
	PortfolioAmounts,
} from '../../../../shared/dashboard';
import { Card } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { change, money, percent, tint, tone } from './format';

export function Metric({
	label,
	icon: Icon,
	value,
	caption,
	color,
	featured = false,
	iconColor = 'bg-primary/10 text-primary',
}: {
	label: string;
	icon: LucideIcon;
	value: string;
	caption: ReactNode;
	color?: string;
	featured?: boolean;
	iconColor?: string;
}) {
	return (
		<Card
			className={cn(
				'@container min-w-0 justify-between gap-1.5 p-3.5 tabular-nums xl:p-4',
				featured &&
					'border-transparent bg-linear-to-br from-brand-light to-brand text-white',
			)}
		>
			<h2
				className={cn(
					'flex items-center gap-2 text-xs font-medium @min-[240px]:text-sm',
					featured ? 'text-white' : 'text-muted-foreground',
				)}
			>
				<span
					className={cn(
						'grid size-7 shrink-0 place-items-center rounded-lg @max-[180px]:hidden',
						featured ? 'bg-white/15' : iconColor,
					)}
				>
					<Icon className="size-4" aria-hidden="true" />
				</span>
				{label}
			</h2>
			<p
				className={cn(
					'text-[clamp(1.05rem,12cqi,1.8rem)] leading-tight font-semibold tracking-tight [overflow-wrap:anywhere]',
					color,
				)}
			>
				{value}
			</p>
			<div
				className={cn(
					'flex min-h-5 items-center text-xs',
					featured ? 'text-white/95' : 'text-muted-foreground',
				)}
			>
				{caption}
			</div>
		</Card>
	);
}

export function Totals({
	total,
	history,
	holdings,
}: {
	total: PortfolioAmounts;
	history?: DashboardHistory | null;
	holdings?: string;
}) {
	const loss = total.profit < 0;
	return (
		<div className={cn('grid gap-3', holdings ? 'grid-cols-3' : 'grid-cols-4')}>
			<Metric
				label={holdings ? 'Hodnota akcií' : 'Hodnota portfolia'}
				icon={BriefcaseBusiness}
				featured
				value={money(total.currentValue)}
				caption={holdings ?? 'Akcie, Portu a krypto'}
			/>
			<Metric
				label="Investováno"
				icon={Coins}
				value={money(total.investedAmount)}
				caption={
					holdings ? 'Historické náklady u brokera' : 'V otevřených pozicích'
				}
			/>
			<Metric
				label={loss ? 'Nerealizovaná ztráta' : 'Nerealizovaný zisk'}
				icon={loss ? TrendingDown : TrendingUp}
				iconColor={tint(total.profit)}
				color={tone(total.profit)}
				value={change(total.profit)}
				caption={
					<span
						className={cn(
							'rounded-md px-1.5 py-0.5 font-semibold',
							tint(total.profitPercent),
						)}
					>
						{percent(total.profitPercent)}
					</span>
				}
			/>
			{!holdings && (
				<Metric
					label="Letos (TWR)"
					icon={ChartNoAxesCombined}
					iconColor="bg-chart-2/15 text-chart-2"
					value={percent(history?.yearReturnPercent ?? null)}
					color={tone(history?.yearReturnPercent ?? null)}
					caption={
						history?.monthReturnPercent != null
							? 'Tento měsíc ' + percent(history.monthReturnPercent)
							: 'Bez dat za tento měsíc'
					}
				/>
			)}
		</div>
	);
}
