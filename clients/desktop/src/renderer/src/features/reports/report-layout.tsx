import { LoaderCircle, RefreshCw, Search } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { dateTime } from '../dashboard/format';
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
	controls: ReactNode;
	children: ReactNode;
}) {
	return (
		<div className="mx-auto max-w-7xl space-y-4 pb-4">
			<div className="flex items-center justify-between gap-4">
				<div>
					<h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
					{view?.data && (
						<p className="mt-1 text-xs text-muted-foreground">
							Přehled sestaven {dateTime(view.data.generatedAt)}
						</p>
					)}
				</div>
				<Button
					variant="outline"
					size="sm"
					disabled={loading}
					onClick={refresh}
				>
					<RefreshCw
						className={loading ? 'animate-spin' : ''}
						aria-hidden="true"
					/>
					{loading ? 'Načítání…' : 'Obnovit'}
				</Button>
			</div>
			<div className="flex flex-wrap items-center justify-between gap-3">
				{controls}
			</div>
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
				className="h-9 w-full rounded-lg border bg-background pr-3 pl-9 text-sm"
			/>
		</label>
	);
}
