import { useState } from 'react';
import type { Currency } from '../../../../shared/dashboard';
import type {
	StockHolding,
	StockPurchasePosition,
} from '../../../../shared/stocks';
import type { StockOrder } from '../../../../shared/portfolio';
import { Button } from '@/components/ui/button';
import { date, money, tone } from '../dashboard/format';
import { DataIssue, Empty } from '../dashboard/section';
import {
	EntryDialog,
	AmountField,
	field,
	input,
	check,
	type EntryActions,
} from '../portfolio/entry-dialog';
import { decimal, today } from '../portfolio/inputs';
import { useResource } from '../reports/use-report';
import { matches } from '../research/format';

const load = () => window.desktop!.reports.orderOptions();
const currencies: Currency[] = ['CZK', 'USD', 'EUR', 'GBP', 'PLN', 'NOK'];
export interface Lot {
	stock: StockHolding['stock'];
	position: StockPurchasePosition;
}

export function OrderDialog({
	lot,
	onSaved,
	...actions
}: Omit<EntryActions, 'onSaved'> & {
	lot?: Lot;
	onSaved: (stockId: string) => void;
}) {
	const options = useResource(lot ? null : load);
	const data = options.view?.data;
	const [search, setSearch] = useState('');
	const [selected, setSelected] = useState('');
	const [account, setAccount] = useState<string | null>(null);
	const [day, setDay] = useState(today);
	const [count, setCount] = useState('');
	const [unit, setUnit] = useState('');
	const [custom, setCustom] = useState(false);
	const [brokerValue, setBrokerValue] = useState('');
	const [brokerCurrency, setBrokerCurrency] = useState<Currency | null>(null);
	const [confirmed, setConfirmed] = useState(false);
	const stocks = (data?.stocks ?? [])
		.filter((entry) => matches(entry.stock, search))
		.sort((a, b) => a.stock.name.localeCompare(b.stock.name, 'cs'));
	const choice = stocks.find((entry) => entry.stock.id === selected);
	const position = lot?.position;
	const stock = lot?.stock ?? choice?.stock;
	const currency = lot?.stock.currency ?? choice?.currency;
	const accountId =
		account ?? data?.accounts.find((item) => item.isDefault)?.id ?? '';
	const accountCurrency = data?.accounts.find(
		(item) => item.id === accountId,
	)?.currency;
	const settlement =
		position?.brokerCost.currency ??
		brokerCurrency ??
		accountCurrency ??
		currency;
	const required = !!position && settlement !== currency;
	const different = custom || required;
	const brokerAmount = decimal(brokerValue);
	const pieces = position?.pieces ?? (/^\d+$/.test(count) ? Number(count) : 0);
	const validCount = pieces > 0 && pieces <= 2147483647;
	const pricePerPiece = decimal(unit);
	const total =
		pricePerPiece !== null && validCount ? pieces * pricePerPiece : null;
	const validDay = !!day && (!position || day >= position.orderDate);
	const valid =
		stock &&
		currency &&
		validCount &&
		validDay &&
		pricePerPiece !== null &&
		(!different || brokerAmount !== null) &&
		(!position || confirmed);
	const submit = () => {
		if (!valid || !stock || !currency || pricePerPiece === null)
			throw new Error('Invalid order.');
		const order: StockOrder = {
			stockId: stock.id,
			date: day,
			pricePerPiece,
			pieces,
			currency,
			...(different && settlement && brokerAmount !== null
				? { brokerTotal: { amount: brokerAmount, currency: settlement } }
				: {}),
		};
		return position
			? window.desktop!.portfolio.sale({ ...order, positionId: position.id })
			: window.desktop!.portfolio.purchase({
					...order,
					...(accountId ? { accountId } : {}),
				});
	};
	function resetBroker() {
		setBrokerValue('');
		setBrokerCurrency(null);
		setCustom(false);
	}
	return (
		<EntryDialog
			{...actions}
			title={position ? 'Uzavřít akciovou pozici' : 'Přidat akciovou pozici'}
			description="Zápis do evidence portfolia. Brokerovi se žádný pokyn neodesílá."
			submitLabel={position ? 'Uzavřít pozici' : 'Uložit nákup'}
			save={valid ? submit : null}
			onSaved={() => onSaved(stock!.id)}
		>
			{options.loading && <p role="status">Načítám akcie a účty…</p>}
			{options.view?.issue && (
				<>
					<DataIssue issue={options.view.issue} />
					<Button type="button" variant="outline" onClick={options.refresh}>
						Zkusit znovu
					</Button>
				</>
			)}
			{lot && (
				<div className="space-y-1 rounded-lg bg-muted/50 p-3">
					<strong>
						{lot.stock.name} · {lot.stock.ticker}
					</strong>
					<p>
						Nákup {date(lot.position.orderDate)} · {pieces} ks ×{' '}
						{money(lot.position.purchasePrice, lot.stock.currency, 4)}
					</p>
					<p className="text-xs text-muted-foreground">
						{lot.position.brokerName ?? 'U brokera'} ·{' '}
						{money(
							lot.position.brokerCost.amount,
							lot.position.brokerCost.currency,
							2,
						)}
					</p>
				</div>
			)}
			{data &&
				(!data.stocks.length ? (
					<Empty>V katalogu nejsou k dispozici žádné akcie.</Empty>
				) : (
					<>
						<div className="grid grid-cols-[2fr_3fr] gap-3">
							<label className={field}>
								<span>Hledat akcii</span>
								<input
									type="search"
									className={input}
									value={search}
									placeholder="Název nebo ticker"
									onChange={(event) => {
										setSearch(event.target.value);
										setSelected('');
										resetBroker();
										setUnit('');
									}}
								/>
							</label>
							<label className={field}>
								<span>Akcie</span>
								<select
									className={input}
									required
									value={selected}
									onChange={(event) => {
										setSelected(event.target.value);
										setUnit('');
										resetBroker();
									}}
								>
									<option value="">
										{stocks.length ? 'Vyberte akcii' : 'Nic nenalezeno'}
									</option>
									{stocks.map(({ stock, exchange, currency }) => (
										<option key={stock.id} value={stock.id}>
											{stock.ticker} · {stock.name} · {exchange} · {currency}
										</option>
									))}
								</select>
							</label>
						</div>
						{data.accounts.length > 0 && (
							<label className={field}>
								<span>Účet u brokera</span>
								<select
									className={input}
									value={accountId}
									onChange={(event) => {
										setAccount(event.target.value);
										resetBroker();
									}}
								>
									<option value="">Bez přiřazeného účtu</option>
									{data.accounts.map((item) => (
										<option key={item.id} value={item.id}>
											{item.label}
											{item.currency && ' · ' + item.currency}
										</option>
									))}
								</select>
							</label>
						)}
					</>
				))}
			{(lot || !!data?.stocks.length) && (
				<>
					<div
						className={
							position
								? 'grid grid-cols-2 gap-3'
								: 'grid grid-cols-[1.25fr_0.8fr_1.2fr] gap-3'
						}
					>
						<label className={field}>
							<span>{position ? 'Datum prodeje' : 'Datum nákupu'}</span>
							<input
								className={input}
								type="date"
								min={position?.orderDate}
								value={day}
								required
								onChange={(event) => setDay(event.target.value)}
							/>
							{day && !validDay && (
								<span className="text-xs text-negative">
									Prodej předchází nákupu.
								</span>
							)}
						</label>
						{!position && (
							<label className={field}>
								<span>Počet kusů</span>
								<input
									className={input}
									required
									inputMode="numeric"
									placeholder="0"
									value={count}
									onChange={(event) => setCount(event.target.value)}
								/>
								{count && !validCount && (
									<span className="text-xs text-negative">
										Zadejte celé kladné číslo.
									</span>
								)}
							</label>
						)}
						<AmountField
							label={
								(position ? 'Prodejní cena za kus' : 'Cena za kus') +
								(currency ? ' · ' + currency : '')
							}
							value={unit}
							onChange={setUnit}
						/>
					</div>
					{currency && (
						<>
							<label className={check}>
								<input
									type="checkbox"
									checked={different}
									disabled={required}
									onChange={(event) => setCustom(event.target.checked)}
								/>
								<span>
									Zadat celkovou částku u brokera
									{required && (
										<span className="block text-xs text-muted-foreground">
											Pro výpočet výsledku zadejte výnos v původní měně účtu (
											{settlement}).
										</span>
									)}
								</span>
							</label>
							{different && (
								<div className="grid grid-cols-[2fr_1fr] gap-3">
									<AmountField
										label={
											position ? 'Přijato od brokera' : 'Zaplaceno u brokera'
										}
										value={brokerValue}
										onChange={setBrokerValue}
									/>
									<label className={field}>
										<span>Měna brokera</span>
										<select
											className={input}
											disabled={!!position}
											value={settlement}
											onChange={(event) => {
												setBrokerCurrency(
													currencies.find(
														(item) => item === event.target.value,
													) ?? null,
												);
												setBrokerValue('');
											}}
										>
											{currencies.map((item) => (
												<option key={item}>{item}</option>
											))}
										</select>
									</label>
								</div>
							)}
							<div className="space-y-1 rounded-lg bg-muted/60 p-3 tabular-nums">
								<div className="flex items-center justify-between gap-2">
									<span>
										{position ? 'Prodej' : 'Nákup'} · {stock?.ticker}
										{validCount && ' · ' + pieces + ' ks'}
									</span>
									<strong>
										{total === null ? '—' : money(total, currency, 2)}
									</strong>
								</div>
								{different && brokerAmount !== null && (
									<div className="flex justify-between text-xs text-muted-foreground">
										U brokera<span>{money(brokerAmount, settlement, 2)}</span>
									</div>
								)}
								{position && total !== null && (
									<div className="flex justify-between text-xs">
										Výsledek bez dividend
										<span
											className={tone(total - position.amounts.investedAmount)}
										>
											{money(
												total - position.amounts.investedAmount,
												currency,
												2,
											)}
										</span>
									</div>
								)}
							</div>
						</>
					)}
					{position && (
						<label className={check}>
							<input
								type="checkbox"
								required
								checked={confirmed}
								onChange={(event) => setConfirmed(event.target.checked)}
							/>
							Potvrzuji uzavření celého nákupu ({pieces} ks {stock?.ticker}).
						</label>
					)}
				</>
			)}
		</EntryDialog>
	);
}
