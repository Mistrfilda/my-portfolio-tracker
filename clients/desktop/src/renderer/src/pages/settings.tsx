import { useEffect, useState } from 'react';
import { Activity, Check, Monitor, Moon, Sun } from 'lucide-react';
import { Link } from 'react-router';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import {
	Card,
	CardContent,
	CardDescription,
	CardHeader,
	CardTitle,
} from '@/components/ui/card';
import { useTheme, type Theme } from '@/lib/theme';
import { cn } from '@/lib/utils';
import { AccountCard } from '@/components/account-card';
import { NotificationSettingsCard } from '@/components/notification-settings';

const themes = [
	{ value: 'light', label: 'Světlý', icon: Sun },
	{ value: 'dark', label: 'Tmavý', icon: Moon },
	{ value: 'system', label: 'Podle systému', icon: Monitor },
] satisfies { value: Theme; label: string; icon: typeof Sun }[];

function ThemePreview({ mode }: { mode: Theme }) {
	return (
		<span
			aria-hidden="true"
			className="relative block h-20 w-full overflow-hidden rounded-lg"
		>
			{(['light', 'dark'] as const).map(
				(variant) =>
					(mode === 'system' || variant === mode) && (
						<span
							key={variant}
							className={cn(
								variant,
								'absolute inset-0 flex overflow-hidden rounded-lg border border-border bg-background',
								mode === 'system' &&
									variant === 'dark' &&
									'[clip-path:inset(0_0_0_50%)]',
							)}
						>
							<span className="flex w-1/4 flex-col gap-1.5 border-r bg-sidebar p-2">
								<span className="mb-1 size-2 rounded-sm bg-brand" />
								<span className="h-1.5 rounded-xs bg-primary/30" />
								<span className="h-1 rounded-xs bg-border" />
								<span className="h-1 rounded-xs bg-border" />
							</span>
							<span className="flex flex-1 flex-col gap-2 p-2">
								<span className="h-1.5 w-1/3 rounded-xs bg-foreground/60" />
								<span className="grid h-4 grid-cols-3 gap-1.5">
									<span className="rounded-sm bg-brand-light" />
									<span className="rounded-sm border bg-card" />
									<span className="rounded-sm border bg-card" />
								</span>
								<span className="flex-1 rounded-sm border bg-card" />
							</span>
						</span>
					),
			)}
		</span>
	);
}

export function SettingsPage() {
	const { theme, setTheme } = useTheme();
	const [version, setVersion] = useState<string | null>(null);

	useEffect(() => {
		let active = true;
		void window.desktop?.getAppInfo().then(
			(info) => {
				if (active) setVersion(info.version);
			},
			() => {
				if (active) setVersion(null);
			},
		);
		return () => {
			active = false;
		};
	}, []);

	return (
		<div className="mx-auto max-w-3xl space-y-4 pb-6">
			<PageHeader
				title="Nastavení"
				actions={
					<Button asChild variant="outline" size="sm">
						<Link to="/system-value">
							<Activity aria-hidden="true" />
							Systémové informace
						</Link>
					</Button>
				}
			/>
			<AccountCard />
			<Card className="gap-4 py-5">
				<CardHeader>
					<CardTitle>Vzhled aplikace</CardTitle>
					<CardDescription>
						V režimu „Podle systému“ se vzhled mění spolu s nastavením Macu.
					</CardDescription>
				</CardHeader>
				<CardContent>
					<div
						className="grid grid-cols-3 gap-3"
						role="group"
						aria-label="Barevný režim"
					>
						{themes.map(({ value, label, icon: Icon }) => (
							<Button
								key={value}
								variant="outline"
								className="h-auto min-w-0 flex-col gap-2.5 rounded-xl p-2.5 shadow-none aria-pressed:border-primary aria-pressed:bg-accent/50 aria-pressed:text-primary aria-pressed:ring-1 aria-pressed:ring-primary"
								aria-pressed={theme === value}
								onClick={() => setTheme(value)}
							>
								<ThemePreview mode={value} />
								<span className="flex w-full items-center gap-2 px-1 text-[13px]">
									<Icon aria-hidden="true" />
									{label}
									{theme === value && (
										<Check className="ml-auto" aria-hidden="true" />
									)}
								</span>
							</Button>
						))}
					</div>
				</CardContent>
			</Card>
			<NotificationSettingsCard />
			<div className="flex items-center justify-between px-1 text-xs text-muted-foreground">
				<p>My Portfolio pro macOS</p>
				{version && <p>Verze {version}</p>}
			</div>
		</div>
	);
}
