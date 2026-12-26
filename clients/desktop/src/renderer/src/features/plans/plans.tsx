import { useCallback, useId, useState } from 'react';
import {
	ArrowLeft,
	ChevronRight,
	Clock3,
	Coins,
	PiggyBank,
	Sparkles,
	Wallet,
} from 'lucide-react';
import type {
	InvestmentPlan,
	InvestmentPlanHeader,
} from '../../../../shared/plans';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { dateTime, money, percent } from '../dashboard/format';
import { Empty, Panel } from '../dashboard/section';
import { Metric } from '../dashboard/totals';
import { ReportLayout } from '../reports/report-layout';
import { ReportPager } from '../reports/report-pager';
import { useResource } from '../reports/use-report';
import { Purchases, Impact, Split } from './allocations';

const decisions = {
	invest_all: 'Investovat celou částku',
	invest_part: 'Investovat část rozpočtu',
	hold_cash: 'Ponechat v hotovosti',
};
const confidence = { low: 'Nízká', medium: 'Střední', high: 'Vysoká' };
const sources = { codex: 'Codex', gemini: 'Gemini', manual: 'Ruční import' };

function originalAmount(item: InvestmentPlanHeader) {
	const { amount, currency } = item.requestedAmount;
	return money(amount, currency, Number.isInteger(amount) ? 0 : 2);
}

export default function Plans() {
	const [page, setPage] = useState(1);
	const [selected, setSelected] = useState<string | null>(null);
	const report = useResource(
		useCallback(() => window.desktop!.reports.investmentPlans(page), [page]),
	);
	const data = report.view?.data;
	if (selected) return <Detail id={selected} back={() => setSelected(null)} />;
	return (
		<ReportLayout
			title="AI investiční plány"
			{...report}
			controls={
				<>
					<p className="text-sm text-muted-foreground">
						Plány z webové aplikace seřazené od nejnovějšího.
					</p>
					<ReportPager
						page={page}
						hasMore={data?.hasMore ?? false}
						onChange={setPage}
					/>
				</>
			}
		>
			{data &&
				(data.items.length ? (
					<Panel title="Uložené plány">
						<ul className="divide-y">
							{data.items.map((item) => {
								const ready = item.deployment !== null;
								const Icon = ready ? Sparkles : Clock3;
								return (
									<li
										key={item.id}
										className="grid grid-cols-[auto_1fr_1.4fr_6rem] items-center gap-4 py-4 text-sm first:pt-0 last:pb-0 [overflow-wrap:anywhere]"
									>
										<span
											className={cn(
												'rounded-lg p-2.5',
												ready
													? 'bg-primary/10 text-primary'
													: 'bg-muted text-muted-foreground',
											)}
										>
											<Icon className="size-4" aria-hidden="true" />
										</span>
										<div className="tabular-nums">
											<h3 className="font-semibold">
												{originalAmount(item)}
												{item.requestedAmount.currency !== 'CZK' && (
													<span className="ml-2 text-xs font-normal text-muted-foreground">
														{money(item.budgetCzk)}
													</span>
												)}
											</h3>
											<p className="mt-1 text-xs text-muted-foreground">
												{dateTime(item.createdAt)}
											</p>
										</div>
										<div>
											{ready ? (
												<>
													<p className="font-medium">
														{decisions[item.deployment]}
													</p>
													<p className="mt-1 text-xs text-muted-foreground">
														{item.tickers.join(' · ') || 'Bez nákupů'}
													</p>
												</>
											) : (
												<span className="text-muted-foreground">
													Čeká na zpracování
												</span>
											)}
										</div>
										{ready && (
											<Button
												size="sm"
												variant="outline"
												aria-label={
													'Otevřít plán ' +
													originalAmount(item) +
													' · ' +
													dateTime(item.createdAt)
												}
												onClick={() => setSelected(item.id)}
											>
												Otevřít <ChevronRight aria-hidden="true" />
											</Button>
										)}
									</li>
								);
							})}
						</ul>
					</Panel>
				) : (
					<Empty>
						{page === 1
							? 'Zatím nemáte žádné uložené investiční plány.'
							: 'Na této stránce už nejsou žádné plány.'}
					</Empty>
				))}
		</ReportLayout>
	);
}

function Detail({ id, back }: { id: string; back: () => void }) {
	const report = useResource(
		useCallback(() => window.desktop!.reports.investmentPlan(id), [id]),
	);
	const data = report.view?.data;
	return (
		<ReportLayout
			title="AI investiční plán"
			{...report}
			controls={
				<>
					<Button size="sm" variant="outline" onClick={back}>
						<ArrowLeft aria-hidden="true" /> Zpět na seznam
					</Button>
					{data && (
						<p className="text-xs text-muted-foreground">
							{sources[data.processingSource]} · Zpracováno{' '}
							{dateTime(data.plan.processedAt)}
						</p>
					)}
				</>
			}
		>
			{data && (
				<>
					<Decision data={data} />
					{data.allocations.length > 0 && (
						<Purchases items={data.allocations} />
					)}
					<Impact data={data} />
				</>
			)}
		</ReportLayout>
	);
}

function Reasoning({ summary }: { summary: string }) {
	const id = useId();
	const [expanded, setExpanded] = useState(false);
	const long = summary.length > 500;
	return (
		<div>
			<p
				id={id}
				className={cn(
					'whitespace-pre-line',
					long && !expanded && 'line-clamp-3',
				)}
			>
				{summary}
			</p>
			{long && (
				<Button
					variant="link"
					size="sm"
					className="px-0"
					aria-controls={id}
					aria-expanded={expanded}
					onClick={() => setExpanded(!expanded)}
				>
					{expanded ? 'Zkrátit zdůvodnění' : 'Celé zdůvodnění'}
				</Button>
			)}
		</div>
	);
}

function Decision({ data }: { data: InvestmentPlan }) {
	const { plan, decision } = data;
	return (
		<>
			<div className="grid grid-cols-3 gap-3 xl:gap-4">
				<Metric
					label="Rozpočet"
					icon={Wallet}
					value={money(plan.budgetCzk)}
					caption={
						plan.requestedAmount.currency === 'CZK'
							? percent(data.requestedAmountToPortfolioPercent, false) +
								' hodnoty akcií'
							: 'Zadáno ' + originalAmount(plan)
					}
				/>
				<Metric
					label="K investování"
					icon={Coins}
					value={money(decision.deployAmountCzk)}
					caption={
						percent(decision.deployedPercentOfBudget, false) + ' rozpočtu'
					}
					iconColor="bg-positive/10 text-positive"
				/>
				<Metric
					label="Rezerva"
					icon={PiggyBank}
					value={money(decision.cashReserveCzk)}
					caption={
						percent((decision.cashReserveCzk / plan.budgetCzk) * 100, false) +
						' rozpočtu'
					}
					iconColor="bg-warning/10 text-warning"
				/>
			</div>
			<Panel
				title={decisions[plan.deployment]}
				description={'Ceny a váhy pozic k ' + dateTime(data.analysisAsOf)}
				actions={
					<span
						className={cn(
							'rounded-md px-2.5 py-1 text-xs font-medium',
							decision.confidence === 'low'
								? 'bg-warning/10 text-warning'
								: 'bg-primary/10 text-primary',
						)}
					>
						{confidence[decision.confidence]} jistota
					</span>
				}
			>
				<div className="space-y-4 text-sm leading-6 [overflow-wrap:anywhere]">
					<Split data={data} />
					<Reasoning summary={decision.summary} />
					{decision.stagingPlan && (
						<div className="rounded-xl bg-muted/50 px-4 py-3">
							<h3 className="font-semibold">Načasování nákupů</h3>
							<p className="whitespace-pre-line">{decision.stagingPlan}</p>
						</div>
					)}
				</div>
			</Panel>
		</>
	);
}
