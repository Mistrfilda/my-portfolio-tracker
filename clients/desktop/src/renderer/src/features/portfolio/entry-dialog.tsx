import { decimal } from './inputs';
import { useRef, useState, type ReactNode } from 'react';
import { Dialog } from 'radix-ui';
import { LoaderCircle, X } from 'lucide-react';
import type { WriteIssue, WriteResult } from '../../../../shared/portfolio';
import { Button } from '@/components/ui/button';

const messages: Record<WriteIssue, string> = {
	permissions:
		'Chybí oprávnění portfolio:write. Po jeho povolení se přihlaste znovu.',
	invalid: 'Zápis se nepodařilo uložit. Zkontrolujte zadané údaje.',
	duplicate:
		'Tento ticker už ve vašem watchlistu je. Zvolte jiný nebo upravte existující titul.',
	conflict:
		'Údaje se změnily nebo už nejsou dostupné. Zavřete formulář a zkontrolujte obnovený přehled.',
	unknown:
		'Uložení se nepodařilo ověřit. Před dalším zápisem zkontrolujte přehled, aby nevznikla duplicita.',
	busy: 'Právě se ukládá jiná změna. Počkejte na její dokončení.',
	session: 'Přihlášení vypršelo. Přihlaste se znovu.',
};

export interface EntryActions<T = { positionId: string }> {
	onClose: () => void;
	refresh: () => void;
	onSaved: (receipt: T) => void;
}

export function EntryDialog<T extends object>({
	title,
	description,
	submitLabel,
	destructive = false,
	onClose,
	onSaved,
	refresh,
	save,
	children,
}: EntryActions<T> & {
	title: string;
	description: string;
	submitLabel: string;
	destructive?: boolean;
	save: (() => Promise<WriteResult<T>>) | null;
	children?: ReactNode;
}) {
	const lock = useRef(false);
	const [busy, setBusy] = useState(false);
	const [issue, setIssue] = useState<WriteIssue | null>(null);
	const blocked = issue === 'unknown' || issue === 'conflict';
	async function submit() {
		if (lock.current || !save || blocked) return;
		lock.current = true;
		setBusy(true);
		setIssue(null);
		let result: WriteResult<T>;
		try {
			result = await save();
		} catch {
			result = { positionId: null, issue: 'unknown' };
		}
		if (result.issue === null) {
			onSaved(result);
			return;
		}
		lock.current = false;
		setBusy(false);
		setIssue(result.issue);
		if (result.issue === 'unknown' || result.issue === 'conflict') refresh();
	}
	return (
		<Dialog.Root
			open
			onOpenChange={(open) => {
				if (!open && !lock.current) onClose();
			}}
		>
			<Dialog.Portal>
				<Dialog.Overlay className="fixed inset-0 z-40 grid place-items-center bg-black/45 p-5">
					<Dialog.Content className="w-full max-w-[560px] overflow-hidden rounded-2xl border bg-card shadow-xl">
						<form
							className="flex max-h-[90vh] flex-col"
							onChange={() => {
								if (issue === 'duplicate' || issue === 'invalid')
									setIssue(null);
							}}
							onSubmit={(event) => {
								event.preventDefault();
								void submit();
							}}
						>
							<div className="flex items-start gap-3 border-b px-6 py-5">
								<div className="min-w-0 flex-1">
									<Dialog.Title className="text-xl font-semibold tracking-tight">
										{title}
									</Dialog.Title>
									<Dialog.Description className="mt-1 text-sm text-muted-foreground">
										{description}
									</Dialog.Description>
								</div>
								<Dialog.Close asChild>
									<Button
										type="button"
										aria-label="Zavřít formulář"
										size="icon-sm"
										variant="ghost"
										disabled={busy}
									>
										<X />
									</Button>
								</Dialog.Close>
							</div>
							{children && (
								<div className="min-h-0 overflow-y-auto px-6 py-5">
									<fieldset
										disabled={busy || blocked}
										className="min-w-0 space-y-4 text-sm"
									>
										{children}
									</fieldset>
								</div>
							)}
							<div className="space-y-3 border-t px-6 py-4">
								{issue && (
									<p
										role="alert"
										className="rounded-lg border border-warning/40 bg-warning/5 p-3 text-sm"
									>
										{messages[issue]}
									</p>
								)}
								<div className="flex justify-end gap-2">
									<Dialog.Close asChild>
										<Button type="button" variant="outline" disabled={busy}>
											{blocked ? 'Zavřít' : 'Zrušit'}
										</Button>
									</Dialog.Close>
									<Button
										type="submit"
										variant={destructive ? 'destructive' : 'default'}
										disabled={!save || busy || blocked}
									>
										{busy && <LoaderCircle className="animate-spin" />}
										{busy ? 'Ukládám…' : submitLabel}
									</Button>
								</div>
							</div>
						</form>
					</Dialog.Content>
				</Dialog.Overlay>
			</Dialog.Portal>
		</Dialog.Root>
	);
}

export const field = 'flex min-w-0 flex-col gap-1.5 text-sm font-medium';
export const input =
	'block h-10 w-full min-w-0 rounded-lg border bg-background px-3 text-sm font-normal tabular-nums focus-visible:outline-primary focus-visible:outline-offset-1';
export const check =
	'flex gap-2 items-start text-sm [&_input]:mt-1 [&_input]:accent-primary';

export function AmountField({
	label,
	value,
	onChange,
	allowZero = false,
	optional = false,
	minimum,
}: {
	label: string;
	value: string;
	onChange: (value: string) => void;
	allowZero?: boolean;
	optional?: boolean;
	minimum?: number;
}) {
	const parsed = decimal(value, allowZero);
	const invalid =
		value !== '' &&
		(parsed === null || (minimum !== undefined && parsed < minimum));
	return (
		<label className={field}>
			<span>{label}</span>
			<input
				className={input}
				inputMode="decimal"
				placeholder={optional ? 'Nepovinné' : '0,00'}
				required={!optional}
				aria-invalid={invalid}
				value={value}
				onChange={(event) => onChange(event.target.value)}
			/>
			{invalid && (
				<span className="text-xs text-negative">
					{minimum !== undefined
						? 'Minimum je ' + minimum.toLocaleString('cs-CZ') + '.'
						: allowZero
							? 'Zadejte nezápornou částku.'
							: 'Zadejte kladnou částku.'}
				</span>
			)}
		</label>
	);
}
