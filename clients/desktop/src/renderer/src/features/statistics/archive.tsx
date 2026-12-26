import { useCallback, useState, type ReactNode } from 'react';
import {
	ArrowLeft,
	ChevronRight,
	FileChartColumn,
	TriangleAlert,
} from 'lucide-react';
import type {
	PeriodReport,
	PeriodReportHeader,
} from '../../../../shared/statistics';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { date, dateTime } from '../dashboard/format';
import { Empty, Panel, Segments } from '../dashboard/section';
import { ReportLayout } from '../reports/report-layout';
import { ReportPager } from '../reports/report-pager';
import { useResource } from '../reports/use-report';
import { BalanceChart } from '../assets/balance-chart';
import { Results, Breakdown } from './results';
import { dates } from './periods';
import { Contributions, Dividends } from './report-tables';

const statuses = {
	completed: { label: 'Dokončeno', color: 'bg-positive/10 text-positive' },
	queued: { label: 'Ve frontě', color: 'bg-muted text-muted-foreground' },
	processing: { label: 'Zpracovává se', color: 'bg-primary/10 text-primary' },
	failed: { label: 'Výpočet selhal', color: 'bg-negative/10 text-negative' },
};

function requested(item: PeriodReportHeader) {
	return date(item.requestedFrom) + ' – ' + date(item.requestedTo);
}

export function Archive({ tabs }: { tabs: ReactNode }) {
	const [page, setPage] = useState(1);
	const [selected, setSelected] = useState<string | null>(null);
	const report = useResource(
		useCallback(() => window.desktop!.reports.periodReports(page), [page]),
	);
	const data = report.view?.data;
	if (selected)
		return <Detail id={selected} back={() => setSelected(null)} tabs={tabs} />;
	return (
		<ReportLayout
			title="Statistiky portfolia"
			{...report}
			controls={
				<>
					{tabs}
					<ReportPager
						page={page}
						hasMore={data?.hasMore ?? false}
						onChange={setPage}
					/>
				</>
			}
		>
			{data && (
				<Panel
					title="Přehledy za období"
					description="Přehledy vytvořené na webu od nejnovějšího. Detail je dostupný po dokončení výpočtu."
				>
					{data.items.length ? (
						<ul className="divide-y">
							{data.items.map((item) => {
								const status = statuses[item.status];
								return (
									<li
										key={item.id}
										className="flex flex-wrap items-center gap-3 py-3 first:pt-0 last:pb-0"
									>
										<span className="rounded-lg bg-muted p-2 text-muted-foreground">
											<FileChartColumn className="size-4" aria-hidden="true" />
										</span>
										<div className="mr-auto text-sm tabular-nums">
											<h3 className="font-semibold">{requested(item)}</h3>
											<p className="mt-1 text-xs text-muted-foreground">
												Vytvořeno {dateTime(item.createdAt)}
											</p>
										</div>
										<span
											className={cn(
												'rounded-md px-2 py-1 text-xs font-medium',
												status.color,
											)}
										>
											{status.label}
										</span>
										<div className="w-24 text-right">
											{item.status === 'completed' && (
												<Button
													size="sm"
													variant="outline"
													aria-label={'Otevřít přehled ' + requested(item)}
													onClick={() => setSelected(item.id)}
												>
													Otevřít <ChevronRight aria-hidden="true" />
												</Button>
											)}
										</div>
									</li>
								);
							})}
						</ul>
					) : (
						<Empty>
							{page === 1
								? 'Zatím nemáte žádné uložené přehledy.'
								: 'Na této stránce už nejsou žádné přehledy.'}
						</Empty>
					)}
				</Panel>
			)}
		</ReportLayout>
	);
}

function Detail({
	id,
	back,
	tabs,
}: {
	id: string;
	back: () => void;
	tabs: ReactNode;
}) {
	const report = useResource(
		useCallback(() => window.desktop!.reports.periodReport(id), [id]),
	);
	const data = report.view?.data;
	return (
		<ReportLayout
			title="Statistiky portfolia"
			{...report}
			controls={
				<>
					{tabs}
					<Button variant="outline" size="sm" onClick={back}>
						<ArrowLeft aria-hidden="true" />
						Zpět na seznam
					</Button>
				</>
			}
		>
			{data && <SavedReport data={data} />}
		</ReportLayout>
	);
}

const sections = [
	{ value: 'summary', label: 'Souhrn' },
	{ value: 'assets', label: 'Příspěvky aktiv' },
	{ value: 'dividends', label: 'Dividendy' },
] as const;
function SavedReport({ data }: { data: PeriodReport }) {
	const [section, setSection] =
		useState<(typeof sections)[number]['value']>('summary');
	const shifted =
		data.from !== data.report.requestedFrom ||
		data.to !== data.report.requestedTo;
	return (
		<>
			<div className="flex flex-wrap items-center justify-between gap-3">
				<div>
					<h2 className="text-lg font-semibold tracking-tight">
						{dates(data)}
					</h2>
					<p className="text-xs text-muted-foreground">
						{shifted && 'Požadováno ' + requested(data.report) + ' · '}Vypočteno{' '}
						{dateTime(data.finishedAt)}
					</p>
				</div>
				<Segments
					label="Obsah přehledu"
					options={sections}
					value={section}
					onChange={setSection}
				/>
			</div>
			{(data.partial || data.warnings.length > 0) && (
				<div
					role="status"
					className="flex items-start gap-2 rounded-xl border border-warning/30 bg-warning/5 px-4 py-3 text-sm"
				>
					<TriangleAlert
						className="mt-0.5 size-4 shrink-0 text-warning"
						aria-hidden="true"
					/>
					<div>
						<strong>
							{data.partial
								? 'Přehled obsahuje neúplné údaje.'
								: 'Upozornění k výpočtu'}
						</strong>
						{data.warnings.map((message, index) => (
							<p key={index} className="mt-1 text-xs">
								{message}
							</p>
						))}
					</div>
				</div>
			)}
			{section === 'summary' && (
				<>
					<Results summary={data.summary} />
					<Panel title="Hodnota a investovaná částka">
						<BalanceChart
							points={data.history}
							currency="CZK"
							label="Hodnota"
							reference="Investováno"
							description="Vývoj hodnoty a investované částky v uloženém přehledu"
						/>
					</Panel>
					<Breakdown primary={data} />
				</>
			)}
			{section === 'assets' && <Contributions assets={data.assets} />}
			{section === 'dividends' && <Dividends dividends={data.dividends} />}
		</>
	);
}
