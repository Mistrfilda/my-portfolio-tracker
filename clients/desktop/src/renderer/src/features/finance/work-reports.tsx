import { useCallback, useState } from 'react';
import {
	ArrowLeft,
	ChevronRight,
	ClipboardList,
	Clock,
	FolderKanban,
	ListChecks,
} from 'lucide-react';
import type { WorkReportDetail } from '../../../../shared/finance';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { date, dateTime } from '../dashboard/format';
import { Empty, Panel } from '../dashboard/section';
import { Metric } from '../dashboard/totals';
import { ReportLayout } from '../reports/report-layout';
import { ReportPager } from '../reports/report-pager';
import { useResource } from '../reports/use-report';
import { hours } from './format';

export default function WorkReports() {
	const [page, setPage] = useState(1);
	const [id, setId] = useState<string | null>(null);
	const report = useResource(
		useCallback(() => window.desktop!.reports.workReports(page), [page]),
	);
	const data = report.view?.data;
	if (id) return <Detail id={id} back={() => setId(null)} />;
	return (
		<ReportLayout
			title="Pracovní přehledy"
			{...report}
			controls={
				<>
					<p className="text-sm text-muted-foreground">
						Seřazeno podle data standupu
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
					<Panel title="Uložené přehledy">
						<ul className="divide-y">
							{data.items.map((item) => (
								<li key={item.id}>
									<button
										type="button"
										className="group flex w-full items-center gap-3 rounded-lg px-2 py-3 text-left text-sm tabular-nums hover:bg-muted/60"
										aria-label={'Otevřít přehled ' + date(item.date)}
										onClick={() => setId(item.id)}
									>
										<span className="rounded-lg bg-accent p-2 text-accent-foreground">
											<ClipboardList className="size-4" aria-hidden="true" />
										</span>
										<span className="flex-1">
											<span className="block font-semibold">
												{date(item.date)}
											</span>
											<span className="mt-1 block text-xs text-muted-foreground">
												Aktualizováno {dateTime(item.updatedAt)}
											</span>
										</span>
										<span className="flex gap-3 text-xs text-muted-foreground xl:gap-6">
											<span className="w-20">
												Projekty · {item.projectCount}
											</span>
											<span className="w-24">Záznamy · {item.entryCount}</span>
										</span>
										<span className="w-16 text-right font-semibold">
											{hours(item.hours)}
										</span>
										<span
											className={cn(
												'ml-2 w-20 rounded-md py-1 text-center text-xs font-medium',
												item.partial
													? 'bg-warning/10 text-warning'
													: 'bg-positive/10 text-positive',
											)}
										>
											{item.partial ? 'Částečný' : 'Úplný'}
										</span>
										<ChevronRight
											aria-hidden="true"
											className="size-4 text-muted-foreground group-hover:text-primary"
										/>
									</button>
								</li>
							))}
						</ul>
					</Panel>
				) : (
					<Empty>Zatím tu nejsou žádné pracovní přehledy.</Empty>
				))}
		</ReportLayout>
	);
}

function Detail({ id, back }: { id: string; back: () => void }) {
	const report = useResource(
		useCallback(() => window.desktop!.reports.workReport(id), [id]),
	);
	const data = report.view?.data;
	return (
		<ReportLayout
			title="Pracovní přehled"
			{...report}
			controls={
				<>
					<Button size="sm" variant="outline" onClick={back}>
						<ArrowLeft aria-hidden="true" /> Zpět na přehledy
					</Button>
					{data && (
						<span className="text-sm font-medium">
							Standup {date(data.report.date)} ·{' '}
							{data.report.partial ? 'Částečný' : 'Úplný'} přehled
						</span>
					)}
				</>
			}
		>
			{data && <Summary data={data} />}
		</ReportLayout>
	);
}

function Summary({ data }: { data: WorkReportDetail }) {
	const { report, from, to } = data;
	return (
		<>
			<div className="grid grid-cols-3 gap-3">
				<Metric
					featured
					label="Odpracováno"
					icon={Clock}
					value={hours(report.hours)}
					caption={from === to ? date(from) : date(from) + ' – ' + date(to)}
				/>
				<Metric
					label="Projekty"
					icon={FolderKanban}
					value={String(report.projectCount)}
					caption="V přehledu"
					iconColor="bg-chart-2/10 text-chart-2"
				/>
				<Metric
					label="Záznamy"
					icon={ListChecks}
					value={String(report.entryCount)}
					caption={'Aktualizováno ' + dateTime(report.updatedAt)}
				/>
			</div>
			{data.warnings.length > 0 && (
				<ul className="space-y-1 rounded-xl border border-warning/30 bg-warning/5 p-4 text-sm [overflow-wrap:anywhere]">
					{data.warnings.map((warning, i) => (
						<li key={i}>{warning}</li>
					))}
				</ul>
			)}
			{data.standup && (
				<Panel title="Osnova pro standup" caption="AI" collapsible>
					<p className="text-sm leading-6 whitespace-pre-wrap [overflow-wrap:anywhere]">
						{data.standup}
					</p>
				</Panel>
			)}
			{data.projects.length ? (
				data.projects.map((project, i) => (
					<Panel
						key={i}
						title={project.name}
						caption={project.client}
						actions={
							<span className="text-sm font-semibold tabular-nums">
								{hours(project.hours)}
							</span>
						}
						collapsible
						className="[overflow-wrap:anywhere]"
					>
						<ul className="divide-y">
							{project.entries.map((entry, j) => (
								<li
									key={j}
									className="flex items-start gap-4 py-3 text-sm first:pt-0 last:pb-0"
								>
									<span className="w-24 shrink-0 text-muted-foreground tabular-nums">
										{date(entry.date)}
									</span>
									<div className="min-w-0 flex-1 space-y-1">
										<p className="font-medium">{entry.task}</p>
										{entry.notes && (
											<p className="whitespace-pre-wrap">{entry.notes}</p>
										)}
										{entry.references.map((reference, k) => (
											<p key={k} className="text-xs text-muted-foreground">
												{reference}
											</p>
										))}
									</div>
									<span className="shrink-0 text-right font-medium tabular-nums">
										{hours(entry.hours)}
										{entry.running && (
											<span className="block text-xs text-warning">
												Běžící při sestavení
											</span>
										)}
									</span>
								</li>
							))}
						</ul>
					</Panel>
				))
			) : (
				<Empty>V tomto období nejsou žádné pracovní záznamy.</Empty>
			)}
		</>
	);
}
