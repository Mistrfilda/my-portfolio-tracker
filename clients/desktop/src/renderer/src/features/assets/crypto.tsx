import { lazy, Suspense, useCallback, useState, type ReactNode } from 'react';
import { ChevronRight } from 'lucide-react';
import type {
	CryptoPortfolio,
	CryptoHolding,
	ClosedCryptoPortfolio,
} from '../../../../shared/assets';
import type { ExchangeRatesMode } from '../../../../shared/reports';
import { cn } from '@/lib/utils';
import {
	change,
	date,
	dateTime,
	money,
	percent,
	tint,
	tone,
	unitPrice,
} from '../dashboard/format';
import { Empty, Panel, Segments } from '../dashboard/section';
import { ReportLayout, ReportSearch } from '../reports/report-layout';
import { useResource } from '../reports/use-report';
import { matches } from '../research/format';
import { AssetTotals, Figures } from './summary';

const PriceHistory = lazy(() => import('../research/price-history'));
const load = () => window.desktop!.reports.crypto();
const modes = [
	{ value: 'open', label: 'Otevřené' },
	{ value: 'closed', label: 'Uzavřené' },
] as const;
const ratesOptions = [
	{ value: 'closing', label: 'Kurz při prodeji' },
	{ value: 'historical', label: 'Historické kurzy' },
] as const;
const quantity = new Intl.NumberFormat('cs-CZ', { maximumFractionDigits: 12 });

export default function Crypto() {
	const [mode, setMode] = useState<'open' | 'closed'>('open');
	const controls = (
		<Segments
			label="Kryptopozice"
			value={mode}
			options={modes}
			onChange={setMode}
		/>
	);
	return mode === 'open' ? (
		<OpenCrypto controls={controls} />
	) : (
		<ClosedCrypto controls={controls} />
	);
}

function OpenCrypto({ controls }: { controls: ReactNode }) {
	const report = useResource(load);
	const data = report.view?.data;
	const [search, setSearch] = useState('');
	return (
		<ReportLayout
			title="Kryptoměny"
			{...report}
			controls={
				<>
					{controls}
					{!!data?.items.length && (
						<ReportSearch value={search} onChange={setSearch} />
					)}
				</>
			}
		>
			{data &&
				(data.items.length ? (
					<Holdings data={data} search={search} />
				) : (
					<Empty>Zatím nemáte žádné otevřené kryptopozice.</Empty>
				))}
		</ReportLayout>
	);
}

function Holdings({ data, search }: { data: CryptoPortfolio; search: string }) {
	const [selected, setSelected] = useState('');
	const items = data.items.filter(({ asset }) => matches(asset, search));
	const current = items.find((item) => item.asset.id === selected) ?? items[0];
	const unpriced = data.items.some((item) => item.price === null);
	const count = data.items.reduce(
		(sum, item) => sum + item.positions.length,
		0,
	);
	return (
		<>
			<AssetTotals total={data.total} count={count} unpriced={unpriced} />
			{current ? (
				<>
					<div className="grid items-start gap-4 min-[1180px]:grid-cols-[minmax(0,4fr)_minmax(0,6fr)]">
						<Panel
							title="Držené měny"
							caption={items.length + ' / ' + data.items.length}
						>
							<div className="grid max-h-96 gap-2 overflow-y-auto tabular-nums">
								{items.map(
									({ asset, pieces, amounts, price, currentValueCzk }) => {
										const share =
											unpriced || !data.total.currentValue
												? null
												: (currentValueCzk / data.total.currentValue) * 100;
										return (
											<button
												key={asset.id}
												type="button"
												aria-pressed={current.asset.id === asset.id}
												onClick={() => setSelected(asset.id)}
												className="group min-w-0 rounded-xl border p-3 text-left hover:bg-muted/70 focus-visible:outline-offset-[-3px] aria-pressed:border-primary/50 aria-pressed:bg-primary/5"
											>
												<span className="flex items-center justify-between gap-2 text-sm font-semibold">
													<span className="truncate">{asset.name}</span>
													<span className="flex shrink-0 items-center gap-1">
														{price === null
															? 'Bez ceny'
															: money(currentValueCzk)}
														<ChevronRight
															className="size-4 text-muted-foreground group-aria-pressed:text-primary"
															aria-hidden="true"
														/>
													</span>
												</span>
												<span className="mt-1 flex flex-wrap items-baseline justify-between gap-1 text-xs text-muted-foreground">
													<span>
														{quantity.format(pieces)} {asset.ticker}
													</span>
													{price !== null && (
														<span className={tone(amounts.profit)}>
															{money(amounts.profit, asset.currency, 2)}
															{amounts.investedAmount !== 0 &&
																' · ' + percent(amounts.profitPercent)}
														</span>
													)}
												</span>
												{share !== null && (
													<span className="mt-2 flex items-center gap-3 text-xs text-muted-foreground">
														<span className="h-1.5 flex-1 overflow-hidden rounded-full bg-muted">
															<span
																className="block h-full rounded-full bg-chart-1"
																style={{
																	width:
																		Math.min(100, Math.max(share, 0)) + '%',
																}}
															/>
														</span>
														{percent(share, false, 1)}
													</span>
												)}
											</button>
										);
									},
								)}
							</div>
						</Panel>
						<div className="min-w-0">
							<Suspense
								fallback={
									<div className="h-72 animate-pulse rounded-xl bg-muted" />
								}
							>
								<PriceHistory
									ticker={current.asset.ticker}
									generatedAt={data.generatedAt}
									currency={current.asset.currency}
									history={current.history}
									description={
										'Vývoj ceny ' +
										current.asset.ticker +
										' v ' +
										current.asset.currency
									}
								/>
							</Suspense>
						</div>
					</div>
					<Purchases item={current} />
				</>
			) : (
				<Empty>Žádná kryptoměna neodpovídá hledání.</Empty>
			)}
		</>
	);
}

function Purchases({ item }: { item: CryptoHolding }) {
	const { asset, pricedAt, price, pieces, amounts, positions } = item;
	return (
		<Panel
			title={'Nákupy · ' + asset.name}
			caption={
				pricedAt
					? 'Cena k ' + dateTime(pricedAt)
					: 'Aktuální cena není k dispozici'
			}
		>
			<Figures
				items={[
					['Množství', quantity.format(pieces) + ' ' + asset.ticker],
					[
						'Průměrná nákupní cena',
						unitPrice(amounts.investedAmount / pieces, asset.currency),
					],
					[
						'Aktuální cena',
						price === null ? '—' : unitPrice(price, asset.currency),
					],
					[
						'Hodnota v ' + asset.currency,
						price === null
							? '—'
							: money(amounts.currentValue, asset.currency, 2),
					],
				]}
			/>
			<div className="mt-4 overflow-x-auto">
				<table className="w-full text-right text-sm whitespace-nowrap tabular-nums [&_th]:pb-3 [&_th]:font-medium [&_td]:py-3 [&_tr>*]:px-2">
					<thead className="text-xs text-muted-foreground">
						<tr>
							<th className="text-left">Datum nákupu</th>
							<th>Množství</th>
							<th>Cena za jednotku</th>
							<th>Uhrazeno u brokera</th>
						</tr>
					</thead>
					<tbody>
						{positions.map((row) => (
							<tr key={row.id} className="border-t">
								<td className="text-left">{date(row.orderDate)}</td>
								<td>
									{quantity.format(row.pieces)} {asset.ticker}
								</td>
								<td>{unitPrice(row.purchasePrice, asset.currency)}</td>
								<td className="font-semibold">
									{money(row.brokerCost.amount, row.brokerCost.currency, 2)}
								</td>
							</tr>
						))}
					</tbody>
				</table>
			</div>
		</Panel>
	);
}

function ClosedCrypto({ controls }: { controls: ReactNode }) {
	const [rates, setRates] = useState<ExchangeRatesMode>('closing');
	const report = useResource(
		useCallback(() => window.desktop!.reports.cryptoClosed(rates), [rates]),
	);
	const data = report.view?.data;
	return (
		<ReportLayout
			title="Kryptoměny"
			{...report}
			controls={
				<>
					{controls}
					<Segments
						label="Přepočet do CZK"
						value={rates}
						options={ratesOptions}
						onChange={setRates}
					/>
				</>
			}
		>
			<p className="text-xs text-muted-foreground">
				{rates === 'closing'
					? 'Nákup i prodej přepočteny kurzem ze dne prodeje.'
					: 'Nákup přepočten kurzem ze dne nákupu, prodej kurzem ze dne prodeje.'}
			</p>
			{data &&
				(data.items.length ? (
					<>
						<AssetTotals total={data.total} count={data.items.length} closed />
						<Sales data={data} />
					</>
				) : (
					<Empty>Zatím nemáte žádné uzavřené kryptopozice.</Empty>
				))}
		</ReportLayout>
	);
}

function Sales({ data }: { data: ClosedCryptoPortfolio }) {
	const [search, setSearch] = useState('');
	const items = data.items.filter(({ asset }) => matches(asset, search));
	return (
		<Panel
			title="Historie prodejů"
			caption={items.length + ' / ' + data.items.length}
			actions={<ReportSearch value={search} onChange={setSearch} />}
		>
			{items.length ? (
				<div className="overflow-x-auto">
					<table className="w-full text-right text-sm whitespace-nowrap tabular-nums [&_th]:pb-3 [&_th]:font-medium [&_td]:py-3 [&_tr>*]:px-2 [&_p]:mt-1 [&_p]:text-xs [&_p]:text-muted-foreground">
						<thead className="text-xs text-muted-foreground">
							<tr>
								<th className="text-left">
									Kryptoměna<p>Množství</p>
								</th>
								<th>
									Prodej<p>Nákup</p>
								</th>
								<th>
									Prodejní cena<p>Nákupní cena</p>
								</th>
								<th>
									Přijato<p>Uhrazeno</p>
								</th>
								<th>
									Výsledek v CZK<p>Výnos</p>
								</th>
							</tr>
						</thead>
						<tbody>
							{items.map(
								({
									asset,
									purchase,
									saleDate,
									salePrice,
									brokerProceeds,
									amountsCzk,
								}) => (
									<tr key={purchase.id} className="border-t">
										<td className="text-left">
											<strong>{asset.name}</strong>
											<p>
												{quantity.format(purchase.pieces)} {asset.ticker}
											</p>
										</td>
										<td>
											{date(saleDate)}
											<p>{date(purchase.orderDate)}</p>
										</td>
										<td>
											{unitPrice(salePrice, asset.currency)}
											<p>{unitPrice(purchase.purchasePrice, asset.currency)}</p>
										</td>
										<td>
											{money(brokerProceeds.amount, brokerProceeds.currency, 2)}
											<p>
												{money(
													purchase.brokerCost.amount,
													purchase.brokerCost.currency,
													2,
												)}
											</p>
										</td>
										<td>
											<strong className={tone(amountsCzk.profit)}>
												{change(amountsCzk.profit)}
											</strong>
											<div>
												<span
													className={cn(
														'inline-block rounded-md px-1.5 py-0.5 text-xs',
														tint(amountsCzk.profit),
													)}
												>
													{amountsCzk.investedAmount
														? percent(amountsCzk.profitPercent)
														: '—'}
												</span>
											</div>
										</td>
									</tr>
								),
							)}
						</tbody>
					</table>
				</div>
			) : (
				<Empty>Žádný prodej neodpovídá hledání.</Empty>
			)}
		</Panel>
	);
}
