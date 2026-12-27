import { useState } from 'react';
import type { Currency } from '../../../../shared/dashboard';
import type { PlanningReceipt } from '../../../../shared/portfolio';
import type {
	ResearchQuote,
	WatchlistEntry,
} from '../../../../shared/research';
import {
	AmountField,
	EntryDialog,
	field,
	input,
	type EntryActions,
} from '../portfolio/entry-dialog';
import { decimal } from '../portfolio/inputs';

const currencies: Currency[] = ['CZK', 'USD', 'EUR', 'GBP', 'PLN', 'NOK'];

export type WatchlistAction =
	| { type: 'add'; quote?: ResearchQuote }
	| { type: 'edit' | 'remove'; entry: WatchlistEntry };

export function WatchlistDialog({
	action,
	...actions
}: EntryActions<PlanningReceipt> & { action: WatchlistAction }) {
	const entry = action.type === 'add' ? null : action.entry;
	const quote = action.type === 'add' ? action.quote : null;
	const [name, setName] = useState(entry?.name ?? quote?.stock.name ?? '');
	const [ticker, setTicker] = useState(
		entry?.ticker ?? quote?.stock.ticker ?? '',
	);
	const [price, setPrice] = useState(entry?.target?.toString() ?? '');
	const [currency, setCurrency] = useState<Currency | null>(
		entry?.currency ?? quote?.currency ?? null,
	);

	if (action.type === 'remove') {
		return (
			<EntryDialog
				{...actions}
				title={'Odebrat ' + action.entry.ticker + ' z watchlistu?'}
				description={
					'Z osobního seznamu se odstraní ' +
					action.entry.name +
					' včetně cílové ceny. Vaše akciové pozice zůstanou beze změny.'
				}
				destructive
				submitLabel="Odebrat titul"
				save={() => window.desktop!.portfolio.removeWatchlist(action.entry.id)}
			/>
		);
	}

	const target = decimal(price);
	const valid =
		name.trim() &&
		ticker.trim() &&
		(!price || (target !== null && target >= 0.01 && currency));
	return (
		<EntryDialog
			{...actions}
			title={entry ? 'Upravit titul' : 'Přidat na watchlist'}
			description="Kurz se páruje podle tickeru a měny. Cílovou cenu můžete doplnit kdykoli později."
			submitLabel={entry ? 'Uložit změny' : 'Přidat titul'}
			save={
				valid
					? () =>
							window.desktop!.portfolio.saveWatchlist({
								id: entry?.id ?? null,
								name: name.trim(),
								ticker: ticker.trim(),
								target,
								currency,
							})
					: null
			}
		>
			<label className={field}>
				Název společnosti
				<input
					required
					className={input}
					maxLength={255}
					value={name}
					onChange={(event) => setName(event.target.value)}
				/>
			</label>
			<label className={field}>
				Ticker
				<input
					required
					className={input}
					maxLength={255}
					value={ticker}
					placeholder="Např. AAPL"
					onChange={(event) => setTicker(event.target.value)}
				/>
			</label>
			<div className="grid grid-cols-[1.4fr_1fr] gap-3">
				<AmountField
					label="Cílová nákupní cena"
					optional
					minimum={0.01}
					value={price}
					onChange={setPrice}
				/>
				<label className={field}>
					Měna
					<select
						className={input}
						required={!!price}
						value={currency ?? ''}
						onChange={(event) =>
							setCurrency(
								currencies.find((unit) => unit === event.target.value) ?? null,
							)
						}
					>
						<option value="">{price ? 'Vyberte měnu' : 'Všechny měny'}</option>
						{currencies.map((unit) => (
							<option key={unit}>{unit}</option>
						))}
					</select>
				</label>
			</div>
			{entry?.target != null && (
				<p className="text-xs text-muted-foreground">
					Pro zrušení cíle ponechte cenu prázdnou.
				</p>
			)}
		</EntryDialog>
	);
}
