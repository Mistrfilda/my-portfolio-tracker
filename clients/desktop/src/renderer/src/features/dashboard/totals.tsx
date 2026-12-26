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
	iconColor = 'bg-primary/10 text-primary',
}: {
	label: string;
	icon: LucideIcon;
	value: string;
	caption: ReactNode;
	color?: string;
	iconColor?: string;
}) {
	return (
		<Card className="@container min-w-0 justify-between gap-2 rounded-2xl border-border/70 p-4 tabular-nums">
			<h2 className="flex items-center gap-2 text-xs font-medium text-muted-foreground @min-[240px]:text-sm">
				<span
					className={cn(
						'flex size-8 shrink-0 items-center justify-center rounded-lg',
						iconColor,
					)}
				>
					<Icon className="size-4" aria-hidden="true" />
				</span>
				{label}
			</h2>
			<p
				className={cn(
					'text-xl font-bold tracking-tight @min-[210px]:text-2xl @min-[270px]:text-3xl',
					color,
				)}
			>
				{value}
			</p>
			<div className="flex min-h-5 items-center text-xs text-muted-foreground">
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
		<div
			className={cn(
				'grid gap-3',
				holdings ? 'grid-cols-3' : 'grid-cols-2 min-[1100px]:grid-cols-4',
			)}
		>
			<Metric
				label={holdings ? 'Hodnota akcií' : 'Hodnota portfolia'}
				icon={BriefcaseBusiness}
				color="text-primary"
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
							'rounded-md px-2 py-1 font-semibold',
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
					iconColor="bg-chart-2/15 text-primary"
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
