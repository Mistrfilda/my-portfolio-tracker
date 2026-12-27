import { useEffect, useState } from 'react';
import { Bell, Power } from 'lucide-react';
import type { NotificationSettings } from '../../../shared/notifications';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

function Setting({
	icon: Icon,
	title,
	description,
	checked,
	disabled,
	onChange,
}: {
	icon: typeof Bell;
	title: string;
	description: string;
	checked: boolean;
	disabled: boolean;
	onChange: (checked: boolean) => void;
}) {
	return (
		<label className="flex items-center gap-4 py-3 first:pt-0 last:pb-0">
			<Icon
				className="size-5 shrink-0 text-muted-foreground"
				aria-hidden="true"
			/>
			<span className="flex-1 space-y-1">
				<span className="block text-sm font-medium">{title}</span>
				<span className="block text-sm text-muted-foreground">
					{description}
				</span>
			</span>
			<input
				type="checkbox"
				role="switch"
				aria-label={title}
				className="h-6 w-10 shrink-0 cursor-pointer appearance-none rounded-full bg-muted-foreground/50 p-0.5 transition-colors checked:bg-primary disabled:cursor-default disabled:opacity-50 before:block before:size-5 before:rounded-full before:bg-white before:shadow-sm before:transition-transform checked:before:translate-x-4"
				checked={checked}
				disabled={disabled}
				onChange={(event) => onChange(event.target.checked)}
			/>
		</label>
	);
}

export function NotificationSettingsCard() {
	const bridge = window.desktop?.notifications;
	const [settings, setSettings] = useState<NotificationSettings | null>(null);
	const [saving, setSaving] = useState(false);
	const [error, setError] = useState<string | null>(null);

	useEffect(() => {
		let active = true;
		void bridge?.getSettings().then(
			(data) => {
				if (active) setSettings(data);
			},
			() => {
				if (active) setError('Nastavení se nepodařilo načíst.');
			},
		);
		return () => {
			active = false;
		};
	}, [bridge]);

	if (!bridge) return null;

	async function save(result: Promise<NotificationSettings>) {
		setSaving(true);
		setError(null);
		try {
			setSettings(await result);
		} catch {
			setError('Změnu se nepodařilo uložit. Zkuste to znovu.');
		} finally {
			setSaving(false);
		}
	}

	return (
		<Card className="gap-4 py-5">
			<CardHeader>
				<CardTitle>Oznámení a spuštění</CardTitle>
			</CardHeader>
			<CardContent className="space-y-3">
				{!settings && !error && (
					<p className="text-sm text-muted-foreground" role="status">
						Načítání…
					</p>
				)}
				{settings && (
					<div className="divide-y">
						<Setting
							icon={Bell}
							title="Zobrazovat oznámení na tomto Macu"
							description={
								!settings.supported
									? 'Tento systém nepodporuje oznámení.'
									: settings.enabled
										? 'Po přihlášení kontrolujeme dividendy, pohyby cen a cíle každou minutu i se zavřeným oknem.'
										: 'Po zapnutí se zobrazí zkušební oznámení. Pokud se macOS zeptá, povolte oznámení pro My Portfolio.'
							}
							checked={settings.enabled}
							disabled={saving || (!settings.supported && !settings.enabled)}
							onChange={(enabled) => void save(bridge.setEnabled(enabled))}
						/>
						<Setting
							icon={Power}
							title="Spouštět při přihlášení do macOS"
							description={
								settings.loginItemAvailable
									? 'My Portfolio se automaticky spustí po přihlášení k Macu.'
									: 'Tato volba je dostupná v nainstalované aplikaci pro macOS.'
							}
							checked={settings.openAtLogin}
							disabled={saving || !settings.loginItemAvailable}
							onChange={(enabled) => void save(bridge.setOpenAtLogin(enabled))}
						/>
					</div>
				)}
				{settings?.deliveryFailed && (
					<p role="alert" className="text-sm text-warning">
						Oznámení se nepodařilo zobrazit. V Nastavení systému otevřete
						Oznámení a povolte je pro My Portfolio.
					</p>
				)}
				{error && (
					<p role="alert" className="text-sm text-destructive">
						{error}
					</p>
				)}
			</CardContent>
		</Card>
	);
}
