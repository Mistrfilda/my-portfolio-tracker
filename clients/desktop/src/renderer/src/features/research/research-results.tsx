import { useState } from 'react';
import { Sparkles } from 'lucide-react';
import type {
	StockAnalysis,
	StockResearch,
	ValuationModel,
} from '../../../../shared/research';
import { cn } from '@/lib/utils';
import {
	AiPrice,
	AnalysisValues,
	Suggestion,
} from '../analyses/analysis-values';
import { dateTime } from '../dashboard/format';
import { Empty, Panel } from '../dashboard/section';
import { estimate, splitAnalysisText } from './format';

const groups = {
	price: 'Modely pro konsenzus',
	reference: 'Doplňkové odhady',
	diagnostic: 'Diagnostické ukazatele',
};
const availability = {
	not_applicable: 'Nepoužije se',
	missing_data: 'Chybí data',
	invalid_data: 'Neplatná data',
};

export function Models({ data }: { data: StockResearch }) {
	const row = data.valuation;
	return (
		<>
			<Panel
				title="Zdroje férové ceny"
				caption={
					data.importedAt
						? 'Import dat ' + dateTime(data.importedAt)
						: 'Bez importu valuací'
				}
			>
				<dl className="grid grid-cols-3 gap-3 text-xs text-muted-foreground">
					{[
						[
							'Konsenzus · ' + row.validModels + ' / ' + row.totalModels,
							estimate(row.consensus),
						],
						['Analytici', estimate(row.analysts)],
						['Poslední AI analýza', estimate(row.ai)],
					].map(([label, value]) => (
						<div key={label} className="rounded-lg bg-muted/50 p-3">
							<dt>{label}</dt>
							<dd className="mt-1 text-lg font-semibold tabular-nums text-foreground">
								{value}
							</dd>
						</div>
					))}
				</dl>
				<p className="mt-3 text-xs leading-5 text-muted-foreground">
					Férová cena vychází z modelového konsenzu a průměru dostupných odhadů
					analytiků a AI. Počítají se pouze srovnatelné ceny v obchodní měně.
				</p>
				{data.valuationNotes.map((note) => (
					<p key={note} className="mt-2 text-sm text-warning">
						{note}
					</p>
				))}
			</Panel>
			{Object.entries(groups).map(([purpose, label]) => {
				const models = data.models.filter((model) => model.purpose === purpose);
				return (
					models.length > 0 && (
						<Panel key={purpose} title={label} collapsible>
							<div className="divide-y">
								{models.map((model) => (
									<div
										key={model.label}
										className="flex items-start justify-between gap-6 py-3 text-sm first:pt-0 last:pb-0"
									>
										<div>
											<h3 className="font-medium">{model.label}</h3>
											{(model.reason || model.description) && (
												<p className="mt-1 text-xs leading-5 text-muted-foreground">
													{model.reason || model.description}
												</p>
											)}
										</div>
										<ModelValue model={model} />
									</div>
								))}
							</div>
						</Panel>
					)
				);
			})}
			{!data.models.length && (
				<Empty>Pro tuto akcii nejsou dostupné žádné modely.</Empty>
			)}
		</>
	);
}

function ModelValue({ model }: { model: ValuationModel }) {
	if (model.availability !== 'available')
		return (
			<span className="shrink-0 rounded-md bg-muted px-2 py-1 text-xs text-muted-foreground">
				{availability[model.availability]}
			</span>
		);
	return (
		<span className="shrink-0 font-semibold tabular-nums">
			{model.price
				? estimate(model.price)
				: model.value !== null
					? model.value.toLocaleString('cs-CZ', { maximumFractionDigits: 2 }) +
						' ' +
						model.unit
					: '—'}
		</span>
	);
}

export function AnalysisHistory({ analyses }: { analyses: StockAnalysis[] }) {
	const [index, setIndex] = useState(0);
	const analysis = analyses[index];
	if (!analysis)
		return <Empty>Pro tuto akcii zatím nemáte uloženou AI analýzu.</Empty>;
	return (
		<Panel
			title="Uložené AI analýzy"
			description="Až pět posledních výsledků pro tuto akcii ve vašem účtu."
			actions={
				<select
					className="rounded-lg border bg-card px-3 py-2 text-sm"
					aria-label="Datum AI analýzy"
					value={index}
					onChange={(event) => setIndex(Number(event.target.value))}
				>
					{analyses.map((item, i) => (
						<option key={i} value={i}>
							{dateTime(item.processedAt ?? item.createdAt)}
							{item.source && ' · ' + item.source}
						</option>
					))}
				</select>
			}
		>
			<div className="space-y-3 rounded-xl border border-primary/15 p-4">
				<p className="flex items-center gap-2 text-xs font-medium text-primary">
					<Sparkles aria-hidden="true" className="size-4" />
					Výsledek k datu analýzy
				</p>
				<div className="flex items-start justify-between gap-4">
					<Suggestion analysis={analysis} />
					<div className="text-right">
						<p className="text-xs text-muted-foreground">Odhad AI</p>
						<AiPrice analysis={analysis} />
					</div>
				</div>
				<AnalysisValues analysis={analysis} />
			</div>
			<div className="mt-5">
				<AnalysisSections sections={analysis.sections} />
			</div>
		</Panel>
	);
}

function sectionStyle(label: string) {
	switch (label) {
		case 'Ocenění':
			return 'rounded-lg bg-primary/5 p-3 ring-1 ring-inset ring-primary/15';
		case 'Dividendy':
			return 'rounded-lg bg-positive/5 p-3 ring-1 ring-inset ring-positive/20';
		case 'Růstové faktory':
		case 'Pozitivní zprávy':
			return 'border-l-2 border-positive/65 pl-3';
		case 'Rizika':
		case 'Rizika koncentrace':
		case 'Geopolitická rizika':
		case 'Negativní zprávy':
			return 'border-l-2 border-negative/65 pl-3';
		case 'Co sledovat':
		case 'Upozornění':
			return 'border-l-2 border-warning/65 pl-3';
	}
}

function AnalysisText({ text }: { text: string }) {
	return splitAnalysisText(text).map((part, index) =>
		index % 2 === 0 ? (
			part
		) : (
			<strong
				key={index}
				className={cn(
					'font-semibold tabular-nums',
					part.startsWith('+')
						? 'text-positive'
						: /^[-−]/.test(part)
							? 'text-negative'
							: 'text-primary',
				)}
			>
				{part}
			</strong>
		),
	);
}

export function AnalysisSections({
	sections,
}: {
	sections: StockAnalysis['sections'];
}) {
	return (
		<div className="space-y-5">
			{sections.map((section) => (
				<section key={section.label} className={sectionStyle(section.label)}>
					<h3 className="mb-1 text-sm font-semibold">{section.label}</h3>
					<p className="whitespace-pre-line text-sm leading-6 text-muted-foreground [overflow-wrap:anywhere]">
						<AnalysisText text={section.text} />
					</p>
				</section>
			))}
		</div>
	);
}
