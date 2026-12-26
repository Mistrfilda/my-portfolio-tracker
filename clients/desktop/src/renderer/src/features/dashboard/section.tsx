import { ChevronDown, CircleAlert } from 'lucide-react';
import { useId, useState, type ReactNode } from 'react';
import type { DashboardIssue } from '../../../../shared/dashboard';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { cn } from '@/lib/utils';

const messages: Record<DashboardIssue, string> = {
	network: 'Server není dostupný. Zkontrolujte připojení k místní síti.',
	server: 'Server nemohl data načíst. Zkuste je obnovit za chvíli.',
	permissions: 'Pro tuto část nemá aplikace potřebné oprávnění.',
	'data-unavailable':
		'Na serveru chybí data potřebná pro výpočet. Zkuste je obnovit později.',
	'invalid-response': 'Server vrátil data v neočekávaném formátu.',
	session: 'Přihlášení není dostupné. Zkontrolujte účet v Nastavení.',
};

export function DataIssue({
	issue,
	section,
	stale = false,
}: {
	issue: DashboardIssue;
	section?: string;
	stale?: boolean;
}) {
	return (
		<div
			role="alert"
			className="flex items-start gap-2 rounded-lg border border-warning/30 bg-warning/5 px-4 py-3 text-sm leading-6"
		>
			<CircleAlert
				className="mt-1 size-4 shrink-0 text-warning"
				aria-hidden="true"
			/>
			<p>
				{section && <strong>{section} · </strong>}
				{messages[issue]}
				{stale && ' Zobrazená data pocházejí z posledního úspěšného načtení.'}
			</p>
		</div>
	);
}

export function Panel({
	title,
	description,
	caption,
	actions,
	collapsible,
	notice,
	children,
	className = '',
}: {
	title: string;
	description?: string;
	caption?: ReactNode;
	actions?: ReactNode;
	collapsible?: boolean;
	notice?: ReactNode;
	children: ReactNode;
	className?: string;
}) {
	const id = useId();
	const [open, setOpen] = useState(true);
	return (
		<Card
			className={cn(
				'min-w-0 gap-4 rounded-2xl border-border/70 p-5',
				className,
			)}
		>
			<div className="flex flex-wrap items-center justify-between gap-2">
				<div>
					<div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
						<h2 className="text-lg font-semibold tracking-tight">{title}</h2>
						{caption && (
							<span className="text-xs text-muted-foreground">{caption}</span>
						)}
					</div>
					{description && (
						<p className="mt-1 text-xs text-muted-foreground">{description}</p>
					)}
				</div>
				{(actions || collapsible) && (
					<div className="flex items-center gap-2">
						{actions}
						{collapsible && (
							<Button
								variant="ghost"
								size="sm"
								className="text-xs text-muted-foreground"
								aria-controls={id}
								aria-expanded={open}
								onClick={() => setOpen(!open)}
							>
								{open ? 'Skrýt' : 'Zobrazit'}
								<span className="sr-only"> {title}</span>
								<ChevronDown
									className={open ? 'rotate-180' : ''}
									aria-hidden="true"
								/>
							</Button>
						)}
					</div>
				)}
			</div>
			{notice}
			<div id={id} hidden={!open} className="min-w-0 empty:hidden">
				{children}
			</div>
		</Card>
	);
}

export function Segments<T extends string>({
	label,
	options,
	value,
	onChange,
}: {
	label: string;
	options: readonly { value: T; label: string; title?: string }[];
	value: T;
	onChange: (value: T) => void;
}) {
	return (
		<div
			role="group"
			aria-label={label}
			className="inline-flex gap-1 rounded-lg bg-muted p-1"
		>
			{options.map((option) => (
				<button
					key={option.value}
					type="button"
					aria-pressed={option.value === value}
					title={option.title}
					className="rounded-md px-3 py-1.5 text-xs font-semibold text-muted-foreground hover:text-primary aria-pressed:bg-card aria-pressed:text-primary aria-pressed:shadow-sm"
					onClick={() => onChange(option.value)}
				>
					{option.label}
				</button>
			))}
		</div>
	);
}

export function Empty({ children }: { children: ReactNode }) {
	return (
		<p className="rounded-lg bg-muted/50 px-4 py-6 text-sm leading-6 text-muted-foreground">
			{children}
		</p>
	);
}
