import { useState } from 'react';
import { ChevronDown } from 'lucide-react';
import type { AnalysisCompany } from '../../../../shared/analyses';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { ReportSearch } from '../reports/report-layout';
import { actions, confidence, matches, price } from '../research/format';
import { AnalysisSections } from '../research/research-results';

const sources = {
	portfolio: 'Portfolio',
	watchlist: 'Watchlist',
	simple_watchlist: 'Jednoduchý watchlist',
	single_stock: 'Samostatná akcie',
};

const columns =
	'grid grid-cols-[minmax(0,1fr)_8rem_6.5rem_1rem] items-center gap-2 px-4 @2xl:grid-cols-[minmax(0,1fr)_9rem_5.5rem_7.5rem_1rem] @2xl:gap-4 xl:px-5';

export function Companies({ companies }: { companies: AnalysisCompany[] }) {
	const [search, setSearch] = useState('');
	const [action, setAction] = useState('');
	const visible = companies.filter(
		({ name, ticker, analysis }) =>
			(!action || (analysis.action ?? 'unknown') === action) &&
			matches({ name: name ?? '', ticker: ticker ?? '' }, search),
	);
	const available = new Set(companies.map((item) => item.analysis.action));

	return (
		<Card className="@container gap-0 overflow-hidden py-0">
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
						className="h-9 rounded-lg border bg-card px-2 text-sm"
						aria-label="Doporučení AI"
						value={action}
						onChange={(event) => setAction(event.target.value)}
					>
						<option value="">Všechny návrhy</option>
						{Object.entries(actions).map(
							([key, label]) =>
								available.has(key as keyof typeof actions) && (
									<option key={key} value={key}>
										{label}
									</option>
								),
						)}
						{available.has(null) && <option value="unknown">Bez návrhu</option>}
					</select>
				</div>
			</div>
			{visible.length > 0 ? (
				<>
					<div
						aria-hidden="true"
						className={cn(
							columns,
							'border-y bg-muted/50 py-2 text-xs font-medium text-muted-foreground',
						)}
					>
						<span>Akcie</span>
						<span>Návrh AI</span>
						<span className="hidden @2xl:block">Jistota AI</span>
						<span className="text-right">Odhad AI</span>
					</div>
					<ul className="divide-y">
						{visible.map((company) => (
							<Company key={company.id} company={company} />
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
						}}
					>
						Zrušit filtry
					</Button>
				</div>
			)}
		</Card>
	);
}

function Company({ company }: { company: AnalysisCompany }) {
	const [open, setOpen] = useState(false);
	const { ticker, name, analysis } = company;
	const { action, currency, low, high, fairPrice } = analysis;
	const certainty = analysis.confidence && confidence[analysis.confidence];

	return (
		<li>
			<button
				type="button"
				className={cn(
					columns,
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
				<span>
					<span
						className={cn(
							'inline-block rounded-md bg-muted px-2 py-1 text-xs font-medium text-muted-foreground',
							(action === 'consider_buying' || action === 'add_more') &&
								'bg-positive/10 text-positive',
							action === 'consider_selling' && 'bg-negative/10 text-negative',
							action === 'hold' && 'bg-primary/10 text-primary',
							action === 'watch_closely' && 'bg-warning/10 text-warning',
						)}
					>
						{action ? actions[action] : 'Bez návrhu'}
					</span>
					{certainty && (
						<span className="mt-1 block text-xs text-muted-foreground @2xl:hidden">
							{certainty} jistota
						</span>
					)}
				</span>
				<span className="hidden text-muted-foreground @2xl:block">
					{certainty ?? '—'}
				</span>
				<span className="text-right font-medium tabular-nums [overflow-wrap:anywhere]">
					<span className="sr-only">Odhad AI </span>
					{price(fairPrice, currency)}
				</span>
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
					<div className="flex flex-wrap justify-between gap-2 text-xs font-medium text-muted-foreground">
						<span className="[overflow-wrap:anywhere]">
							{name && name + ' · '}
							{sources[company.type]}
						</span>
						{currency && low !== null && high !== null && (
							<span>
								Rozpětí odhadu {price(low, currency)} – {price(high, currency)}
							</span>
						)}
					</div>
					{!!analysis.sections.length && (
						<AnalysisSections sections={analysis.sections} />
					)}
				</div>
			)}
		</li>
	);
}
