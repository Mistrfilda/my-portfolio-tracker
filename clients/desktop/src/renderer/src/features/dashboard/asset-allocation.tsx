import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router';
import type { DashboardSummary } from '../../../../shared/dashboard';
import { money, percent } from './format';
import { Empty, Panel } from './section';

export function AssetAllocation({ summary }: { summary: DashboardSummary }) {
	const [highlight, setHighlight] = useState<string | null>(null);
	const { stocks, portu, crypto, total } = summary;
	const assets = [
		{
			name: 'Akcie',
			to: '/stocks',
			value: stocks.amounts.currentValue,
			color: 'var(--chart-1)',
		},
		{
			name: 'Portu',
			to: '/portu',
			value: portu.currentValue,
			color: 'var(--chart-2)',
		},
		{
			name: 'Krypto',
			to: '/crypto',
			value: crypto.currentValue,
			color: 'var(--chart-3)',
		},
	].sort((a, b) => b.value - a.value);
	const active = assets.find((asset) => asset.to === highlight) ?? assets[0]!;
	const share = (value: number) =>
		total.currentValue > 0 ? (value / total.currentValue) * 100 : null;
	const stops: string[] = [];
	let offset = 0;
	for (const { value, color } of assets) {
		const start = offset;
		offset += share(value) ?? 0;
		stops.push(`${color} ${start}% ${offset}%`);
	}

	return (
		<Panel title="Složení portfolia" collapsible className="@container">
			{total.currentValue === 0 && total.investedAmount === 0 ? (
				<Empty>
					V portfoliu zatím nejsou žádné otevřené investice. Po jejich přidání
					ve webové aplikaci zde uvidíte přehled.
				</Empty>
			) : (
				<div className="flex h-full flex-col items-center justify-evenly gap-4 @min-[460px]:flex-row @min-[460px]:gap-10">
					{total.currentValue > 0 &&
						assets.every(({ value }) => value >= 0) && (
							<div
								aria-hidden="true"
								className="grid size-40 shrink-0 place-items-center rounded-full p-5 @min-[460px]:size-32 @min-[460px]:p-4"
								style={{
									background: 'conic-gradient(' + stops.join(',') + ')',
								}}
							>
								<div className="flex size-full flex-col items-center justify-center rounded-full bg-card">
									<span className="text-xl font-semibold tracking-tight tabular-nums">
										{percent(share(active.value), false, 1)}
									</span>
									<span className="text-xs text-muted-foreground">
										{active.name}
									</span>
								</div>
							</div>
						)}
					<ul className="w-full max-w-md divide-y text-[13px] tabular-nums">
						{assets.map(({ to, name, color, value }) => (
							<li key={to}>
								<Link
									to={to}
									onMouseEnter={() => setHighlight(to)}
									onMouseLeave={() => setHighlight(null)}
									onFocus={() => setHighlight(to)}
									onBlur={() => setHighlight(null)}
									className="group flex items-center gap-2 rounded-md py-2.5 hover:text-primary focus-visible:text-primary"
								>
									<span
										className="size-2.5 shrink-0 rounded-full"
										style={{ backgroundColor: color }}
									/>
									<span className="font-medium">{name}</span>
									<span className="ml-auto text-right font-semibold [overflow-wrap:anywhere]">
										{money(value)}
									</span>
									<span className="w-12 shrink-0 text-right text-xs text-muted-foreground">
										{percent(share(value), false, 1)}
									</span>
									<ChevronRight
										aria-hidden="true"
										className="size-3.5 shrink-0 text-muted-foreground group-hover:text-primary"
									/>
								</Link>
							</li>
						))}
					</ul>
				</div>
			)}
		</Panel>
	);
}
