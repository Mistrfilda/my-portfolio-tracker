import { useMemo, useState } from 'react';
import { ChevronDown } from 'lucide-react';
import type { AnalysisCompany } from '../../../../shared/analyses';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { ReportSearch } from '../reports/report-layout';
import {
	actions,
	compareCompanies,
	estimate,
	matches,
} from '../research/format';
import { AnalysisSections } from '../research/research-results';
import { yieldLevels } from '../stocks/yield-heatmap';
import {
	AiPrice,
	AnalysisValues,
	DividendYield,
	Suggestion,
} from './analysis-values';

const sources = {
	portfolio: 'Portfolio',
	watchlist: 'Watchlist',
	simple_watchlist: 'Jednoduchý watchlist',
	single_stock: 'Samostatná akcie',
};

function columns(showMarket: boolean) {
	return cn(
		'grid grid-cols-[minmax(0,1fr)_8rem_7rem_1rem] items-center gap-2 px-4 @2xl:gap-3 xl:px-5',
		showMarket && '@2xl:grid-cols-[minmax(0,1fr)_8rem_7rem_7.5rem_5.5rem_1rem]',
	);
}

export function Companies({ companies }: { companies: AnalysisCompany[] }) {
	const [search, setSearch] = useState('');
	const [group, setGroup] = useState('');
	const [action, setAction] = useState('');
	const sorted = useMemo(
		() => [...companies].sort(compareCompanies),
		[companies],
	);
	const level = useMemo(
		() =>
			yieldLevels(
				companies.map(({ analysis }) => analysis.dividendYieldPercent),
			),
		[companies],
	);
	const visible = sorted.filter(
		({ name, ticker, analysis, type }) =>
			(!group || group === type) &&
			(!action || (analysis.action ?? 'unknown') === action) &&
			matches({ name: name ?? '', ticker: ticker ?? '' }, search),
	);
	const available = new Set(
		companies.map((item) => item.analysis.action ?? 'unknown'),
	);
	const showMarket = companies.some(
		({ analysis }) =>
			analysis.snapshotPrice || analysis.dividendYieldPercent !== null,
	);

	return (
		<Card className="@container gap-0 overflow-hidden py-0">
			<div className="flex flex-wrap items-center gap-2 border-b p-4 text-xs xl:px-5">
				<span className="mr-1 font-medium text-muted-foreground">
					Souhrn doporučení
				</span>
				{Array.from(available).map((key) => (
					<button
						type="button"
						className={cn(
							'rounded-lg px-2.5 py-1.5 font-medium aria-pressed:ring-2 aria-pressed:ring-primary',
							actions[key].color,
						)}
						key={key}
						aria-pressed={key === action}
						onClick={() => setAction(action === key ? '' : key)}
					>
						{actions[key].label} ·{' '}
						{
							companies.filter((c) => (c.analysis.action ?? 'unknown') === key)
								.length
						}
					</button>
				))}
			</div>
			<div className="flex flex-wrap items-center justify-between gap-3 p-4 xl:p-5">
				<h2 className="flex items-center gap-2 font-semibold tracking-tight">
					Společnosti
					<span className="rounded-md bg-muted px-2 py-0.5 text-xs font-medium tabular-nums text-muted-foreground">
						{visible.length !== companies.length && visible.length + ' / '}
						{companies.length}
					</span>
				</h2>
				<div className="flex flex-wrap items-center gap-2">
					<ReportSearch value={search} onChange={setSearch} />
					<select
						aria-label="Skupina firem"
						className="h-9 rounded-lg border bg-card px-2 text-sm"
						value={group}
						onChange={(e) => setGroup(e.target.value)}
					>
						<option value="">Všechny skupiny</option>
						{Array.from(new Set(companies.map((c) => c.type))).map((type) => (
							<option key={type} value={type}>
								{sources[type]} (
								{companies.filter((c) => c.type === type).length})
							</option>
						))}
					</select>
					<select
						className="h-9 rounded-lg border bg-card px-2 text-sm"
						aria-label="Doporučení AI"
						value={action}
						onChange={(event) => setAction(event.target.value)}
					>
						<option value="">Všechny návrhy</option>
						{Object.entries(actions).map(
							([key, { label }]) =>
								available.has(key as keyof typeof actions) && (
									<option key={key} value={key}>
										{label}
									</option>
								),
						)}
					</select>
				</div>
			</div>
			{visible.length > 0 ? (
				<>
					<div
						aria-hidden="true"
						className={cn(
							columns(showMarket),
							'border-y bg-muted/50 py-2 text-xs font-medium text-muted-foreground',
						)}
					>
						<span>Akcie</span>
						<span>Návrh AI</span>
						{showMarket && (
							<span className="hidden text-right @2xl:block">
								Cena při analýze
							</span>
						)}
						<span className="text-right">Odhad AI</span>
						{showMarket && (
							<span
								className="hidden text-right @2xl:block"
								title="Očekávaný roční dividendový výnos"
							>
								Div. výnos
							</span>
						)}
					</div>
					<ul className="divide-y">
						{visible.map((company) => (
							<Company
								key={company.id}
								company={company}
								showMarket={showMarket}
								level={level(company.analysis.dividendYieldPercent)}
							/>
						))}
					</ul>
				</>
			) : (
				<div className="flex flex-wrap items-center justify-between gap-2 border-t p-4 text-sm text-muted-foreground">
					Žádná společnost neodpovídá filtrům.
					<Button
						size="sm"
						variant="outline"
						onClick={() => {
							setSearch('');
							setAction('');
							setGroup('');
						}}
					>
						Zrušit filtry
					</Button>
				</div>
			)}
		</Card>
	);
}

function Company({
	company,
	showMarket,
	level,
}: {
	company: AnalysisCompany;
	showMarket: boolean;
	level: number | undefined;
}) {
	const [open, setOpen] = useState(company.type === 'single_stock');
	const { ticker, name, analysis } = company;
	const { snapshotPrice, dividendYieldPercent } = analysis;

	return (
		<li>
			<button
				type="button"
				className={cn(
					columns(showMarket),
					'w-full py-3 text-left text-sm transition-colors hover:bg-muted/50 focus-visible:-outline-offset-2 aria-expanded:bg-primary/5',
				)}
				aria-expanded={open}
				onClick={() => setOpen(!open)}
			>
				<span className="min-w-0">
					<span className="block font-semibold [overflow-wrap:anywhere]">
						{ticker || name || 'Bez názvu'}
					</span>
					{ticker && name && (
						<span
							className="mt-0.5 block truncate text-xs text-muted-foreground"
							title={name}
						>
							{name}
						</span>
					)}
				</span>
				<Suggestion analysis={analysis} />
				{company.summary && (
					<span className="order-last col-span-full line-clamp-2 text-xs leading-5 text-muted-foreground">
						{company.summary}
					</span>
				)}
				{showMarket && (
					<span
						className={cn(
							'order-last col-span-2 text-xs tabular-nums text-muted-foreground [overflow-wrap:anywhere] @2xl:order-none @2xl:col-span-1 @2xl:text-right @2xl:text-sm',
							!snapshotPrice && 'hidden @2xl:block',
						)}
					>
						<span className="@2xl:sr-only">Cena při analýze </span>
						{estimate(snapshotPrice)}
					</span>
				)}
				<AiPrice analysis={analysis} />
				{showMarket && (
					<span
						className={cn(
							'order-last col-span-2 text-right text-xs text-muted-foreground @2xl:order-none @2xl:col-span-1 @2xl:text-sm',
							dividendYieldPercent === null && 'hidden @2xl:block',
						)}
					>
						<span className="@2xl:sr-only">Div. výnos </span>
						<DividendYield value={dividendYieldPercent} level={level} />
					</span>
				)}
				<ChevronDown
					aria-hidden="true"
					className={cn(
						'size-4 text-muted-foreground transition-transform',
						open && 'rotate-180',
					)}
				/>
			</button>
			{open && (
				<div className="space-y-4 border-t border-primary/10 p-4 xl:p-5">
					<div className="text-xs font-medium text-muted-foreground [overflow-wrap:anywhere]">
						{name && name + ' · '}
						{sources[company.type]}
					</div>
					<AnalysisValues analysis={analysis} compact />
					{!!analysis.sections.length && (
						<AnalysisSections sections={analysis.sections} />
					)}
				</div>
			)}
		</li>
	);
}
