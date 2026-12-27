import type { StockAnalysis } from '../../../../shared/research';
import { cn } from '@/lib/utils';
import { percent, tint } from '../dashboard/format';
import { actions, confidence, estimate, price } from '../research/format';
import { bands } from '../stocks/yield-heatmap';

const assessments = {
	undervalued: { label: 'Podhodnocená', color: 'text-positive' },
	fairly_valued: { label: 'Férově oceněná', color: 'text-primary' },
	overvalued: { label: 'Nadhodnocená', color: 'text-negative' },
	uncertain: { label: 'Nejisté ocenění', color: 'text-muted-foreground' },
};

const dividends = {
	growing: { label: 'Rostoucí', color: 'text-positive' },
	stable: { label: 'Stabilní', color: 'text-primary' },
	at_risk: { label: 'V ohrožení', color: 'text-negative' },
	not_paid: { label: 'Nevyplácí se', color: 'text-muted-foreground' },
	unknown: { label: 'Neznámá', color: 'text-muted-foreground' },
};

export function Suggestion({ analysis }: { analysis: StockAnalysis }) {
	const action = actions[analysis.action ?? 'unknown'];
	const certainty = analysis.confidence && confidence[analysis.confidence];
	return (
		<span className="flex flex-col items-start gap-1 text-xs font-medium">
			<span className={cn('rounded-md px-2 py-1', action.color)}>
				{action.label}
			</span>
			{certainty && (
				<span className={certainty.color}>{certainty.label} jistota</span>
			)}
		</span>
	);
}

export function AiPrice({ analysis }: { analysis: StockAnalysis }) {
	const { fairPrice, currency, assessment, marginOfSafetyPercent } = analysis;
	const rating = assessment && assessments[assessment];
	return (
		<span className="flex flex-col items-end gap-1 tabular-nums [overflow-wrap:anywhere]">
			<span
				className={cn(
					'font-semibold',
					fairPrice === null || !currency
						? 'text-muted-foreground'
						: (rating?.color ?? 'text-primary'),
				)}
				title={rating?.label}
			>
				<span className="sr-only">Odhad AI </span>
				{price(fairPrice, currency)}
			</span>
			{marginOfSafetyPercent !== null && (
				<span
					className="flex flex-wrap items-center justify-end gap-x-1 text-xs text-muted-foreground"
					title="Bezpečnostní rezerva vzhledem k férové ceně"
				>
					Rezerva
					<span
						className={cn(
							'rounded-md px-1.5 py-0.5 font-medium',
							tint(marginOfSafetyPercent),
						)}
					>
						{percent(marginOfSafetyPercent)}
					</span>
				</span>
			)}
		</span>
	);
}

export function DividendYield({
	value,
	level,
}: {
	value: number | null;
	level?: number;
}) {
	const band = level === undefined ? undefined : bands[level];
	return (
		<span
			className={cn(
				'rounded-md px-2 py-1 font-semibold tabular-nums',
				band?.color ?? 'text-muted-foreground',
			)}
			title={
				band
					? band.label + ' očekávaný výnos v rámci analýzy'
					: 'Očekávaný dividendový výnos'
			}
		>
			{percent(value, false)}
		</span>
	);
}

export function AnalysisValues({
	analysis,
	compact = false,
}: {
	analysis: StockAnalysis;
	compact?: boolean;
}) {
	const {
		low,
		high,
		currency,
		assessment,
		dividendStatus,
		dividendYieldPercent,
		snapshotPrice,
	} = analysis;
	const items: [label: string, value: string, color: string][] = [];
	if (!compact && snapshotPrice)
		items.push([
			'Cena při analýze',
			estimate(snapshotPrice),
			'text-foreground',
		]);
	if (currency && low !== null && high !== null)
		items.push([
			'Rozpětí odhadu',
			price(low, currency) + ' – ' + price(high, currency),
			'text-primary',
		]);
	if (assessment) {
		const { label, color } = assessments[assessment];
		items.push(['Ocenění AI', label, color]);
	}
	if (!compact && dividendYieldPercent !== null)
		items.push([
			'Dividendový výnos',
			percent(dividendYieldPercent, false),
			'text-primary',
		]);
	if (dividendStatus) {
		const { label, color } = dividends[dividendStatus];
		items.push(['Dividenda', label, color]);
	}
	if (!items.length) return null;
	return (
		<dl className="flex flex-wrap gap-x-6 gap-y-3 rounded-lg bg-muted/50 p-3 text-xs text-muted-foreground">
			{items.map(([label, value, color]) => (
				<div key={label}>
					<dt>{label}</dt>
					<dd
						className={cn(
							'mt-1 font-semibold tabular-nums [overflow-wrap:anywhere]',
							color,
						)}
					>
						{value}
					</dd>
				</div>
			))}
		</dl>
	);
}
