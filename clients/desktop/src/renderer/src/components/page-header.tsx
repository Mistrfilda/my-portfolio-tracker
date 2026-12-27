import type { ReactNode } from 'react';
import { Clock3, RefreshCw } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { dateTime } from '@/features/dashboard/format';

export function PageHeader({
	title,
	generatedAt,
	note,
	loading,
	refresh,
	actions,
}: {
	actions?: ReactNode;
	title: string;
	generatedAt?: string;
	note?: string;
	loading?: boolean;
	refresh?: () => void;
}) {
	return (
		<header className="window-drag sticky top-0 z-30 mb-1 flex min-h-20 items-center justify-between gap-4 bg-background/95 py-3 backdrop-blur-md">
			<div>
				<h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
				{generatedAt && (
					<p className="mt-1 flex items-center gap-1.5 text-xs text-muted-foreground">
						<Clock3 className="size-3.5 shrink-0" aria-hidden="true" />
						<span>
							Sestaveno{' '}
							<time dateTime={generatedAt}>{dateTime(generatedAt)}</time>
							{note && ' · ' + note}
						</span>
					</p>
				)}
			</div>
			{loading && !refresh && (
				<span role="status" className="text-sm text-muted-foreground">
					Načítám přehled…
				</span>
			)}
			<div className="flex items-center gap-2">
				{actions}
				{refresh && (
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
				)}
			</div>
		</header>
	);
}
