import {
	ChartNoAxesColumnIncreasing,
	Check,
	ExternalLink,
	LoaderCircle,
	LogOut,
	SlidersHorizontal,
} from 'lucide-react';
import { Link } from 'react-router';
import type { SessionIssue } from '../../../shared/session';
import { useSession } from '@/lib/session';
import { Button } from '@/components/ui/button';
import {
	Card,
	CardContent,
	CardDescription,
	CardFooter,
	CardHeader,
	CardTitle,
} from '@/components/ui/card';

const messages: Record<SessionIssue, string> = {
	network:
		'Server není dostupný. Zkontrolujte připojení k místní síti a zkuste to znovu.',
	server: 'Server nemohl požadavek dokončit. Zkuste to prosím znovu.',
	denied: 'Přístup k účtu nebyl povolen. Přihlášení můžete zopakovat.',
	timeout: 'Čas pro přihlášení vypršel. Zkuste se přihlásit znovu.',
	storage:
		'Uložené přihlášení nelze bezpečně přečíst nebo uložit. Zkontrolujte dostupnost Klíčenky a zkuste to znovu.',
	expired:
		'Přihlášení vypršelo nebo se nepodařilo bezpečně obnovit. Přihlaste se znovu.',
	browser: 'Nepodařilo se otevřít přihlašování v prohlížeči. Zkuste to znovu.',
	'invalid-response': 'Server vrátil neočekávanou odpověď. Zkuste to znovu.',
	permissions: 'Účet nemá potřebné oprávnění pro tuto aplikaci.',
	'logout-incomplete':
		'Z tohoto Macu jste odhlášeni. Ukončení relace na serveru se nepodařilo potvrdit.',
};

export function ConnectAccount({ title }: { title: string }) {
	return (
		<div className="flex min-h-full flex-col">
			<div className="window-drag h-14 shrink-0" />
			<div className="mx-auto my-auto w-full max-w-md pb-14 text-center">
				<AccountCard title={title} />
				<Button
					asChild
					variant="ghost"
					size="sm"
					className="mt-4 text-muted-foreground"
				>
					<Link to="/settings">
						<SlidersHorizontal aria-hidden="true" />
						Upravit vzhled
					</Link>
				</Button>
			</div>
		</div>
	);
}

export function AccountCard({ title }: { title?: string }) {
	const { state, available, bridgeError, run } = useSession();
	const status = state?.status;
	const busy = !state || status === 'restoring' || status === 'signing-out';
	return (
		<Card className={title ? 'gap-5 pt-8 pb-5' : 'gap-4 py-5'}>
			<CardHeader>
				{title ? (
					<>
						<span className="mx-auto mb-3 grid size-14 place-items-center rounded-2xl bg-linear-to-br from-brand-light to-brand text-white shadow-sm">
							<ChartNoAxesColumnIncreasing
								className="size-9"
								aria-hidden="true"
							/>
						</span>
						<h1 className="text-center text-2xl font-semibold tracking-tight">
							{title}
						</h1>
					</>
				) : (
					<>
						<CardTitle>
							{status === 'signed-in' ? 'Váš účet' : 'Připojení účtu'}
						</CardTitle>
						{state && (
							<CardDescription className="[overflow-wrap:anywhere]">
								{state.connection.name} · {state.connection.serverUrl}
							</CardDescription>
						)}
					</>
				)}
			</CardHeader>
			<CardContent
				className={
					title
						? 'space-y-5 px-8 [&>div]:justify-center [&>p]:justify-center'
						: 'space-y-4'
				}
			>
				{!available ? (
					<p className="text-sm leading-6 text-muted-foreground">
						V prohlížeči je dostupný jen náhled. Pro přihlášení otevřete
						aplikaci My Portfolio na Macu.
					</p>
				) : busy ? (
					<p
						role="status"
						className="flex items-center gap-2 text-sm text-muted-foreground"
					>
						<LoaderCircle className="size-4 animate-spin" aria-hidden="true" />
						{status === 'signing-out'
							? 'Odhlašování…'
							: 'Ověřování přihlášení…'}
					</p>
				) : status === 'signed-in' && state.user ? (
					<div className="flex flex-wrap items-center justify-between gap-4">
						<div className="flex min-w-0 items-center gap-3">
							<div className="flex size-10 shrink-0 items-center justify-center rounded-full bg-positive/10 text-positive">
								<Check className="size-5" aria-hidden="true" />
							</div>
							<div className="min-w-0">
								<p className="truncate text-sm font-medium">
									{state.user.name || state.user.username}
								</p>
								<p className="truncate text-xs text-muted-foreground">
									{state.user.username}
								</p>
								<p role="status" className="mt-1 text-xs text-positive">
									Účet je připojený
								</p>
							</div>
						</div>
						<Button variant="outline" onClick={() => run('signOut')}>
							<LogOut aria-hidden="true" />
							Odhlásit se
						</Button>
					</div>
				) : status === 'signing-in' ? (
					<>
						<p role="status" className="flex items-center gap-2 text-sm">
							<LoaderCircle
								className="size-4 animate-spin"
								aria-hidden="true"
							/>
							Dokončete přihlášení v prohlížeči.
						</p>
						<p className="text-sm text-muted-foreground">
							Po povolení přístupu se vrátíte do aplikace.
						</p>
						<Button variant="outline" onClick={() => run('cancelSignIn')}>
							Zrušit přihlášení
						</Button>
					</>
				) : status === 'unavailable' ? (
					<div className="flex flex-wrap gap-3">
						<Button onClick={() => run('retry')}>Zkusit znovu</Button>
						<Button variant="outline" onClick={() => run('signOut')}>
							Odhlásit z tohoto Macu
						</Button>
					</div>
				) : (
					<>
						<p className="max-w-xl text-sm leading-6 text-muted-foreground">
							V prohlížeči se přihlaste a povolte aplikaci číst údaje o vašem
							portfoliu.
						</p>
						<Button
							className={title ? 'h-10 w-full' : undefined}
							onClick={() => run('signIn')}
						>
							<ExternalLink aria-hidden="true" />
							Přihlásit se
						</Button>
					</>
				)}
				{state?.issue && (
					<p
						role="alert"
						className="rounded-lg border border-warning/30 bg-warning/5 px-4 py-3 text-sm leading-6"
					>
						{messages[state.issue]}
					</p>
				)}
				{bridgeError && (
					<p role="alert" className="text-sm text-destructive">
						Spojení s aplikací se přerušilo. Zkuste aplikaci znovu otevřít.
					</p>
				)}
			</CardContent>
			{title && state && (
				<CardFooter className="justify-center border-t pt-4 text-xs text-muted-foreground [overflow-wrap:anywhere]">
					{state.connection.name} · {state.connection.serverUrl}
				</CardFooter>
			)}
		</Card>
	);
}
