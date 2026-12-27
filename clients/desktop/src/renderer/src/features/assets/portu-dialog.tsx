import { useState } from 'react';
import type { PortuPosition } from '../../../../shared/assets';
import { date, money, tone } from '../dashboard/format';
import {
	EntryDialog,
	AmountField,
	field,
	input,
	check,
	type EntryActions,
} from '../portfolio/entry-dialog';
import { decimal, today } from '../portfolio/inputs';

export function PortuDialog({
	position,
	...actions
}: EntryActions & { position: PortuPosition }) {
	const { history, amounts, currency } = position;
	const [day, setDay] = useState(today);
	const previous = history.find((point) => point.date === day);
	const initial = previous ?? amounts;
	const [value, setValue] = useState(String(initial.currentValue));
	const [invested, setInvested] = useState(String(initial.investedAmount));
	const [update, setUpdate] = useState(true);
	const [overwrite, setOverwrite] = useState(false);
	const currentValue = decimal(value, true);
	const investedAmount = decimal(invested, true);
	const validDate = day !== '' && day >= position.startDate;
	const save =
		validDate &&
		currentValue !== null &&
		investedAmount !== null &&
		(!previous || overwrite)
			? () =>
					window.desktop!.portfolio.portu({
						positionId: position.id,
						date: day,
						currency,
						currentValue,
						investedAmount,
						updatePosition: update,
						...(previous
							? {
									previous: {
										currentValue: previous.currentValue,
										investedAmount: previous.investedAmount,
									},
								}
							: {}),
					})
			: null;
	function changeDay(next: string) {
		const point = history.find((item) => item.date === next);
		setDay(next);
		setOverwrite(false);
		setUpdate(next >= today() && next >= (history.at(-1)?.date ?? ''));
		setValue(String((point ?? amounts).currentValue));
		setInvested(String((point ?? amounts).investedAmount));
	}
	return (
		<EntryDialog
			{...actions}
			title="Aktualizovat hodnotu Portu"
			description={
				position.name + ' · ' + currency + ' · od ' + date(position.startDate)
			}
			submitLabel={previous ? 'Přepsat hodnotu' : 'Uložit hodnotu'}
			save={save}
		>
			<label className={field}>
				<span>Datum záznamu</span>
				<input
					className={input}
					type="date"
					required
					min={position.startDate}
					value={day}
					onChange={(event) => changeDay(event.target.value)}
				/>
				{day && !validDate && (
					<span className="text-xs text-negative">
						Datum předchází začátku investice.
					</span>
				)}
			</label>
			<div className="grid grid-cols-2 gap-3">
				<AmountField
					label={'Hodnota portfolia · ' + currency}
					value={value}
					onChange={setValue}
					allowZero
				/>
				<AmountField
					label={'Celkem investováno · ' + currency}
					value={invested}
					onChange={setInvested}
					allowZero
				/>
			</div>
			{currentValue !== null && investedAmount !== null && (
				<div className="flex justify-between rounded-lg bg-muted/60 p-3">
					Zisk / ztráta
					<strong className={tone(currentValue - investedAmount)}>
						{money(currentValue - investedAmount, currency, 2)}
					</strong>
				</div>
			)}
			<label className={check}>
				<input
					type="checkbox"
					checked={update}
					onChange={(event) => setUpdate(event.target.checked)}
				/>
				<span>
					Aktualizovat i aktuální zůstatek portfolia
					<span className="block text-xs text-muted-foreground">
						Při vypnutí se změní jen historie ke zvolenému dni.
					</span>
				</span>
			</label>
			{previous && (
				<div className="rounded-lg border border-warning/40 bg-warning/5 p-3">
					<p className="mb-2">
						K {date(day)} už je uloženo{' '}
						{money(previous.currentValue, currency, 2)}, investováno{' '}
						{money(previous.investedAmount, currency, 2)}.
					</p>
					<label className={check}>
						<input
							required
							type="checkbox"
							checked={overwrite}
							onChange={(event) => setOverwrite(event.target.checked)}
						/>
						Přepsat existující záznam
					</label>
				</div>
			)}
		</EntryDialog>
	);
}
