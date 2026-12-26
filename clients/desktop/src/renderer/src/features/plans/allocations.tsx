import { ChartNoAxesCombined, ChevronDown } from 'lucide-react';
import type { Allocation, InvestmentPlan } from '../../../../shared/plans';
import { cn } from '@/lib/utils';
import { Figures } from '../assets/summary';
import { dateTime, money, percent } from '../dashboard/format';
import { Panel } from '../dashboard/section';
import { price } from '../research/format';
import { ResearchButton } from '../research/research-dialog';

const colors = ['bg-chart-1', 'bg-positive', 'bg-chart-3'];
const origins = {
	portfolio: 'V portfoliu',
	watchlist: 'Watchlist',
	new: 'Nová společnost',
};
const values = {
	undervalued: 'Podhodnocená',
	fairly_valued: 'Férově oceněná',
	overvalued: 'Nadhodnocená',
	uncertain: 'Nejisté',
};
const diversification = {
	improves: 'Lepší diverzifikace',
	neutral: 'Diverzifikace beze změny',
	worsens: 'Horší diverzifikace',
};

export function Split({ data }: { data: InvestmentPlan }) {
	const parts = data.allocations.map((item, index) => ({
		label: item.stockAssetTicker,
		amount: item.allocationAmountCzk,
		share: item.allocationPercentOfBudget,
		color: colors[index],
	}));
	const cash = data.decision.cashReserveCzk;
	if (cash > 0)
		parts.push({
			label: 'Rezerva',
			amount: cash,
			share: (cash / data.plan.budgetCzk) * 100,
			color: 'bg-muted-foreground/50',
		});
	return (
		<div className="space-y-2.5">
			<div
				aria-hidden="true"
				className="flex h-3 gap-0.5 overflow-hidden rounded-full bg-muted"
			>
				{parts.map((part, index) => (
					<span
						key={index}
						className={part.color}
						style={{ flexGrow: part.amount }}
					/>
				))}
			</div>
			<ul
				aria-label="Rozdělení rozpočtu"
				className="flex flex-wrap gap-x-6 gap-y-2 text-xs tabular-nums"
			>
				{parts.map((part, index) => (
					<li key={index} className="flex items-center gap-2">
						<span
							className={cn('size-2.5 shrink-0 rounded-full', part.color)}
						/>
						<strong className="font-semibold">{part.label}</strong>
						<span>{percent(part.share, false)}</span>
						<span className="text-muted-foreground">{money(part.amount)}</span>
					</li>
				))}
			</ul>
		</div>
	);
}

function Notes({ title, items }: { title: string; items: string[] }) {
	if (!items.length) return null;
	return (
		<div>
			<h4 className="font-semibold">{title}</h4>
			<ul className="mt-1 list-disc space-y-1 pl-5 marker:text-warning">
				{items.map((note, i) => (
					<li key={i}>{note}</li>
				))}
			</ul>
		</div>
	);
}

export function Purchases({ items }: { items: Allocation[] }) {
	return (
		<Panel
			title="Doporučené nákupy"
			description="Rozbalením zobrazíte ceny, zdůvodnění a rizika jednotlivých nákupů."
		>
			<div className="divide-y text-sm leading-6 [overflow-wrap:anywhere]">
				{items.map((item, index) => (
					<details key={item.stockAssetTicker} className="group">
						<summary className="grid cursor-pointer list-none grid-cols-[auto_1fr_auto_auto_auto] items-center gap-4 rounded-lg px-2 py-3 hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring">
							<span className={cn('size-2.5 rounded-full', colors[index])} />
							<div>
								<p className="font-semibold">{item.stockAssetName}</p>
								<p className="text-xs text-muted-foreground">
									{[item.stockAssetTicker, item.exchange, origins[item.source]]
										.filter(Boolean)
										.join(' · ')}
								</p>
							</div>
							<div className="text-right tabular-nums">
								<p>
									{percent(item.beforePortfolioPercent, false)} →{' '}
									{percent(item.projectedPortfolioPercent, false)}
								</p>
								<p className="text-xs text-muted-foreground">
									Váha v portfoliu
								</p>
							</div>
							<div className="min-w-28 text-right tabular-nums">
								<p className="font-semibold">
									{money(item.allocationAmountCzk)}
								</p>
								<p className="text-xs text-muted-foreground">
									{percent(item.allocationPercentOfBudget, false)} rozpočtu
								</p>
							</div>
							<ChevronDown
								className="size-4 text-muted-foreground group-open:rotate-180"
								aria-hidden="true"
							/>
						</summary>
						<Company item={item} />
					</details>
				))}
			</div>
		</Panel>
	);
}

function Company({ item }: { item: Allocation }) {
	const { dividendSafety: safety, valuation, dataQuality } = item;
	return (
		<div className="space-y-4 px-2 pt-1 pb-5">
			<Figures
				items={[
					['Použitá cena', price(item.priceUsed, item.currency)],
					['Max. nákupní cena', price(item.maxBuyPrice, item.currency)],
					['Odhad celých akcií', item.estimatedWholeShares ?? '—'],
					['Dividendový výnos', percent(safety.dividendYieldPercent, false)],
				]}
			/>
			<div className="grid gap-5 xl:grid-cols-2">
				<div className="space-y-3">
					<div>
						<h4 className="font-semibold">Investiční teze</h4>
						<p>{item.investmentThesis}</p>
					</div>
					<div>
						<h4 className="font-semibold">Proč nyní</h4>
						<p>{item.whyNow}</p>
					</div>
					<div>
						<h4 className="font-semibold">
							Ocenění akcie · {values[valuation.assessment]}
						</h4>
						<p>{valuation.summary}</p>
						{valuation.currency && (
							<div className="mt-2 rounded-lg bg-muted/50 p-3">
								<p className="font-medium">Férová cena · {valuation.method}</p>
								<dl className="mt-2 grid grid-cols-3 gap-2 tabular-nums">
									<div>
										<dt className="text-xs text-muted-foreground">
											Dolní odhad
										</dt>
										<dd>{price(valuation.fairValueLow, valuation.currency)}</dd>
									</div>
									<div>
										<dt className="text-xs text-muted-foreground">
											Základní odhad
										</dt>
										<dd className="font-semibold">
											{price(valuation.fairValueBase, valuation.currency)}
										</dd>
									</div>
									<div>
										<dt className="text-xs text-muted-foreground">
											Horní odhad
										</dt>
										<dd>
											{price(valuation.fairValueHigh, valuation.currency)}
										</dd>
									</div>
								</dl>
							</div>
						)}
					</div>
					<Notes title="Hlavní rizika" items={item.keyRisks} />
				</div>
				<div className="space-y-3">
					<div>
						<h4 className="font-semibold">
							Bezpečnost dividendy ·{' '}
							{safety.status === 'strong' ? 'Vysoká' : 'Přijatelná'}
						</h4>
						<p>{safety.summary}</p>
					</div>
					<dl className="space-y-2">
						{[
							[
								'Výplatní poměr ze zisku',
								percent(safety.earningsPayoutRatioPercent, false),
							],
							[
								'Výplatní poměr z cash flow',
								percent(safety.cashFlowPayoutRatioPercent, false),
							],
							['Historie výplat', safety.dividendHistory],
							['Zadlužení', safety.debtAssessment],
							['Krytí dividendy v sektoru', safety.sectorAppropriateCoverage],
						].map(([label, value]) => (
							<div key={label} className="grid grid-cols-[2fr_3fr] gap-3">
								<dt className="text-muted-foreground">{label}</dt>
								<dd>{value}</dd>
							</div>
						))}
					</dl>
					<Notes title="Omezení dat" items={dataQuality.issues} />
				</div>
			</div>
			<div className="flex flex-wrap items-center justify-between gap-2 border-t pt-3">
				<p
					className={cn(
						'text-xs',
						dataQuality.status === 'limited'
							? 'text-warning'
							: 'text-muted-foreground',
					)}
				>
					Kvalita dat ·{' '}
					{dataQuality.status === 'limited' ? 'Omezená' : 'Dostatečná'}
				</p>
				{item.stockAssetId && (
					<div>
						<ResearchButton
							stock={{
								id: item.stockAssetId,
								name: item.stockAssetName,
								ticker: item.stockAssetTicker,
							}}
						>
							<ChartNoAxesCombined className="mr-2 size-4" aria-hidden="true" />{' '}
							Aktuální detail akcie
						</ResearchButton>
					</div>
				)}
			</div>
		</div>
	);
}

export function Impact({ data }: { data: InvestmentPlan }) {
	const { portfolioImpact, alternatives } = data;
	return (
		<>
			<Panel
				title="Dopad na portfolio"
				description={
					data.referenceAnalysisProcessedAt
						? 'Výchozí analýza z ' + dateTime(data.referenceAnalysisProcessedAt)
						: undefined
				}
				caption={diversification[portfolioImpact.diversificationAssessment]}
			>
				<div className="space-y-4 text-sm leading-6 [overflow-wrap:anywhere]">
					<Figures
						items={[
							['Akcie před nákupy', money(data.portfolioValueCzk)],
							[
								'Rozpočet vůči portfoliu',
								percent(data.requestedAmountToPortfolioPercent, false),
							],
							[
								'Podíl po plném vkladu',
								percent(data.requestedAmountToProjectedPortfolioPercent, false),
							],
							[
								'Akcie po nákupech',
								money(data.projectedStockPortfolioValueCzk),
							],
						]}
					/>
					<p>{portfolioImpact.summary}</p>
					<div className="grid gap-4 empty:hidden xl:grid-cols-2">
						<Notes
							title="Rizika koncentrace"
							items={portfolioImpact.concentrationRisksAfter}
						/>
						<Notes title="Hlavní rizika plánu" items={data.keyRisks} />
					</div>
				</div>
			</Panel>
			{alternatives.length > 0 && (
				<Panel title="Zvažované alternativy" collapsible>
					<ul className="divide-y text-sm leading-6 [overflow-wrap:anywhere]">
						{alternatives.map((item, index) => (
							<li
								key={index}
								className="grid gap-3 py-4 first:pt-0 last:pb-0 lg:grid-cols-[1fr_1.5fr_1.5fr]"
							>
								<div>
									<h3 className="font-semibold">{item.stockAssetName}</h3>
									<p className="text-xs text-muted-foreground">
										{item.stockAssetTicker} · {origins[item.source]}
									</p>
								</div>
								<div>
									<h4 className="text-xs text-muted-foreground">
										Důvod vyřazení
									</h4>
									<p>{item.reasonRejected}</p>
								</div>
								<div>
									<h4 className="text-xs text-muted-foreground">
										Kdy znovu zvážit
									</h4>
									<p>{item.watchCondition}</p>
								</div>
							</li>
						))}
					</ul>
				</Panel>
			)}
		</>
	);
}
