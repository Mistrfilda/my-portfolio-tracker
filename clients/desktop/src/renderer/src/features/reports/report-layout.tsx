import { LoaderCircle, Search } from 'lucide-react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/components/page-header';
import { DataIssue } from '../dashboard/section';
import type { DashboardSection } from '../dashboard/use-dashboard';

export function ReportLayout({
	title,
	view,
	loading,
	refresh,
	controls,
	children,
}: {
	title: string;
	view: DashboardSection<{ generatedAt: string }> | undefined;
	loading: boolean;
	refresh: () => void;
	controls?: ReactNode;
	children: ReactNode;
}) {
	return (
		<div className="mx-auto max-w-7xl space-y-4 pb-4">
			<PageHeader
				title={title}
				generatedAt={view?.data?.generatedAt}
				loading={loading}
				refresh={refresh}
			/>
			{controls && (
				<div className="flex flex-wrap items-center justify-between gap-3">
					{controls}
				</div>
			)}
			{loading && (
				<p
					role="status"
					className="flex items-center gap-2 text-sm text-muted-foreground"
				>
					<LoaderCircle className="size-4 animate-spin" aria-hidden="true" />
					Načítám přehled…
				</p>
			)}
			{!view && (
				<div
					aria-hidden="true"
					className="h-52 animate-pulse rounded-xl border bg-card"
				/>
			)}
			{view?.issue && (
				<DataIssue
					issue={view.issue}
					stale={view.data !== null}
					section={title}
				/>
			)}
			{children}
		</div>
	);
}

export function ReportSearch({
	value,
	onChange,
}: {
	value: string;
	onChange: (value: string) => void;
}) {
	return (
		<label className="relative block min-w-36">
			<Search
				aria-hidden="true"
				className="absolute left-3 top-2.5 size-4 text-muted-foreground"
			/>
			<input
				type="search"
				aria-label="Název nebo ticker"
				placeholder="Název nebo ticker…"
				value={value}
				onChange={(event) => onChange(event.target.value)}
				className="h-9 w-full rounded-lg border bg-card pr-3 pl-9 text-sm"
			/>
		</label>
	);
}
