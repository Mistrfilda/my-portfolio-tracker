import { useState } from 'react';
import { Bell, ChevronDown, ChevronRight } from 'lucide-react';
import { Link } from 'react-router';
import type { DashboardIssue } from '../../../../shared/dashboard';
import type {
	NotificationHistory,
	NotificationItem,
} from '../../../../shared/notifications';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { notificationRoutes } from '@/lib/notification-routes';
import { cn } from '@/lib/utils';
import { DataIssue } from '../dashboard/section';
import { ReportLayout } from './report-layout';
import { useResource } from './use-report';

const latest = () => window.desktop!.notifications.history(null);
const day = new Intl.DateTimeFormat('cs-CZ', { dateStyle: 'long' });
const time = new Intl.DateTimeFormat('cs-CZ', { timeStyle: 'short' });
const colors = {
	dividends: 'bg-positive/10 text-positive',
	goals: 'bg-warning/10 text-warning',
	overview: 'bg-primary/10 text-primary',
	portu: 'bg-chart-2/10 text-chart-2',
	stocks: 'bg-primary/10 text-primary',
};

function byDay(items: NotificationItem[]) {
	const days = new Map<string, NotificationItem[]>();
	for (const item of items) {
		const date = day.format(new Date(item.createdAt));
		const group = days.get(date);
		if (group) group.push(item);
		else days.set(date, [item]);
	}
	return days;
}

function Message({ item }: { item: NotificationItem }) {
	const { icon: Icon, label, to } = notificationRoutes[item.target];
	return (
		<li>
			<Link
				to={to}
				className="group flex items-center gap-4 px-4 py-4 text-sm transition-colors hover:bg-muted/60 focus-visible:-outline-offset-2 xl:px-5"
			>
				<span
					className={cn(
						'grid size-10 shrink-0 place-items-center rounded-xl',
						colors[item.target],
					)}
				>
					<Icon className="size-5" aria-hidden="true" />
				</span>
				<div className="min-w-0 flex-1 [overflow-wrap:anywhere]">
					<div className="flex items-baseline gap-2.5">
						<h3 className="font-semibold">{item.title}</h3>
						<time
							className="text-xs tabular-nums text-muted-foreground"
							dateTime={item.createdAt}
						>
							{time.format(new Date(item.createdAt))}
						</time>
					</div>
					<p className="mt-1 leading-5 text-muted-foreground">{item.body}</p>
				</div>
				<span className="flex shrink-0 items-center gap-1 text-xs font-medium text-muted-foreground group-hover:text-primary">
					{label}
					<ChevronRight className="size-4" aria-hidden="true" />
				</span>
			</Link>
		</li>
	);
}

function History({
	first,
	refreshing,
}: {
	first: NotificationHistory;
	refreshing: boolean;
}) {
	const [{ items, nextCursor }, setPage] = useState(first);
	const [loading, setLoading] = useState(false);
	const [issue, setIssue] = useState<DashboardIssue | null>(null);
	const current = new Date(first.generatedAt);
	const today = day.format(current);
	current.setDate(current.getDate() - 1);
	const yesterday = day.format(current);

	async function loadMore() {
		if (!nextCursor || loading) return;
		setLoading(true);
		setIssue(null);
		try {
			const result = await window.desktop!.notifications.history(nextCursor);
			if (result.data) {
				setPage({ ...result.data, items: [...items, ...result.data.items] });
			} else {
				setIssue(result.issue);
			}
		} catch {
			setIssue('network');
		} finally {
			setLoading(false);
		}
	}

	return (
		<>
			{Array.from(byDay(items), ([date, messages]) => (
				<section key={date}>
					<h2 className="mb-2 flex items-baseline gap-2 text-sm font-semibold">
						{date === today || date === yesterday ? (
							<>
								{date === today ? 'Dnes' : 'Včera'}
								<span className="text-xs font-normal text-muted-foreground">
									{date}
								</span>
							</>
						) : (
							date
						)}
					</h2>
					<Card className="overflow-hidden py-0">
						<ul className="divide-y">
							{messages.map((item) => (
								<Message key={item.id} item={item} />
							))}
						</ul>
					</Card>
				</section>
			))}
			{issue && <DataIssue issue={issue} section="Starší oznámení" />}
			{nextCursor && (
				<div className="flex justify-center">
					<Button
						variant="outline"
						onClick={loadMore}
						disabled={loading || refreshing}
					>
						<ChevronDown aria-hidden="true" />
						{loading ? 'Načítání…' : 'Načíst starší oznámení'}
					</Button>
				</div>
			)}
		</>
	);
}

export default function Notifications() {
	const report = useResource(latest);
	const data = report.view?.data;
	return (
		<ReportLayout title="Centrum oznámení" {...report}>
			{data &&
				(data.items.length ? (
					<History
						key={data.generatedAt}
						first={data}
						refreshing={report.loading}
					/>
				) : (
					<Card className="items-center gap-2 px-4 py-12 text-center">
						<Bell
							className="mb-2 size-7 text-muted-foreground"
							aria-hidden="true"
						/>
						<h2 className="font-semibold">Zatím nemáte žádná oznámení</h2>
						<p className="text-sm text-muted-foreground">
							Tady najdete zprávy o dividendách, pohybech cen a cílech
							portfolia.
						</p>
					</Card>
				))}
		</ReportLayout>
	);
}
