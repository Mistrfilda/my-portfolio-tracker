import { useState } from 'react';
import { ChevronDown } from 'lucide-react';
import type { PeriodAsset, PeriodReport } from '../../../../shared/statistics';
import { cn } from '@/lib/utils';
import { date, change, money, percent, tone } from '../dashboard/format';
import { Empty, Panel, Segments } from '../dashboard/section';
import { Figures } from '../assets/summary';
import { ReportSearch } from '../reports/report-layout';
import { normalize } from '../stocks/filter';
import { rankedAssets } from './periods';

const kinds = { stock: 'Akcie', crypto: 'Kryptoměny', portu: 'Portu' };
const orders = [
	{ value: 'best', label: 'Nejvyšší příspěvek' },
	{ value: 'worst', label: 'Nejnižší příspěvek' },
] as const;
const amount = (value: number | null) =>
	value === null ? '—' : money(value, 'CZK', 2);

export function Contributions({ assets }: { assets: PeriodAsset[] }) {
	const [search, setSearch] = useState('');
	const [kind, setKind] = useState('');
	const [order, setOrder] = useState<(typeof orders)[number]['value']>('best');
	const items = rankedAssets(
		assets.filter(
			(asset) =>
				(!kind || kind === asset.kind) &&
				normalize(asset.name + ' ' + (asset.ticker ?? '')).includes(
					normalize(search.trim()),
				),
		),
		order,
	);
	const maximum = Math.max(
		0,
		...items.map((item) => Math.abs(item.contribution ?? 0)),
	);
	return (
		<Panel
			title="Příspěvky aktiv"
			caption={items.length + ' / ' + assets.length}
			description="Výsledek každého aktiva včetně čistých dividend za zvolené období."
		>
			{assets.length ? (
				<>
					<div className="mb-4 flex flex-wrap items-center justify-between gap-2">
						<Segments
							label="Pořadí aktiv"
							options={orders}
							value={order}
							onChange={setOrder}
						/>
						<div className="flex flex-wrap gap-2">
							<select
								aria-label="Typ aktiva"
								value={kind}
								onChange={(event) => setKind(event.target.value)}
								className="rounded-lg border bg-background px-3 text-sm"
							>
								<option value="">Všechna aktiva</option>
								{Object.entries(kinds).map(([id, name]) => (
									<option key={id} value={id}>
										{name}
									</option>
								))}
							</select>
							<ReportSearch value={search} onChange={setSearch} />
						</div>
					</div>
					{items.length ? (
						<div className="divide-y tabular-nums">
							{items.map((item, index) => (
								<details
									key={item.kind + item.name + item.ticker + index}
									className="group py-1"
								>
									<summary className="grid cursor-pointer list-none grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1fr)_1rem] items-center gap-3 rounded-lg px-2 py-3 text-sm hover:bg-muted/50">
										<span className="min-w-0">
											<strong className="block truncate">{item.name}</strong>
											<span className="text-xs text-muted-foreground">
												{kinds[item.kind]}
												{item.ticker && ' · ' + item.ticker}
												{item.warnings.length > 0 && (
													<span className="text-warning"> · Neúplná data</span>
												)}
											</span>
										</span>
										<span className="text-right">
											<span className="block text-xs text-muted-foreground">
												Vývoj ceny
											</span>
											<span className={tone(item.priceChangePercent)}>
												{percent(item.priceChangePercent)}
											</span>
										</span>
										<span
											className={cn(
												'text-right font-semibold',
												tone(item.contribution),
											)}
										>
											{item.contribution === null
												? '—'
												: change(item.contribution)}
											<span className="mt-1.5 block h-1.5 rounded-full bg-muted">
												{item.contribution !== null && maximum > 0 && (
													<span
														className={cn(
															'ml-auto block h-full rounded-full',
															item.contribution < 0
																? 'bg-negative'
																: 'bg-positive',
														)}
														style={{
															width:
																(Math.abs(item.contribution) / maximum) * 100 +
																'%',
														}}
													/>
												)}
											</span>
										</span>
										<ChevronDown
											className="size-4 text-muted-foreground group-open:rotate-180"
											aria-hidden="true"
										/>
									</summary>
									<div className="space-y-2 pb-3">
										<Figures
											items={[
												['Hodnota na začátku', amount(item.valueAtStart)],
												['Hodnota na konci', amount(item.valueAtEnd)],
												['Nákupy', amount(item.purchases)],
												['Prodeje', amount(item.sales)],
											]}
										/>
										<p className="px-2 text-sm">
											Čisté dividendy · {amount(item.netDividends)}
										</p>
										{item.warnings.map((message, i) => (
											<p key={i} className="px-2 text-xs text-warning">
												{message}
											</p>
										))}
									</div>
								</details>
							))}
						</div>
					) : (
						<Empty>Žádné aktivum neodpovídá filtrům.</Empty>
					)}
				</>
			) : (
				<Empty>Přehled neobsahuje žádná aktiva.</Empty>
			)}
		</Panel>
	);
}

export function Dividends({
	dividends,
}: {
	dividends: PeriodReport['dividends'];
}) {
	const [search, setSearch] = useState('');
	const items = dividends.items.filter((item) =>
		normalize(item.name + ' ' + item.ticker).includes(normalize(search.trim())),
	);
	return (
		<Panel
			title="Dividendy za období"
			actions={
				!!dividends.items.length && (
					<ReportSearch value={search} onChange={setSearch} />
				)
			}
		>
			<Figures
				items={[
					['Počet dividend', dividends.items.length],
					['Hrubé dividendy', amount(dividends.gross)],
					['Sražená daň', amount(dividends.tax)],
					['Čisté dividendy', amount(dividends.net)],
				]}
			/>
			<div className="mt-4 overflow-x-auto">
				{items.length ? (
					<table className="w-full text-right text-sm whitespace-nowrap tabular-nums [&_th]:pb-3 [&_th]:font-medium [&_td]:py-3 [&_tr>*]:px-2">
						<thead className="text-xs text-muted-foreground">
							<tr>
								<th className="text-left">Společnost</th>
								<th>Ex-date / výplata</th>
								<th>Kusy</th>
								<th>Hrubá / čistá</th>
								<th>Čistá v CZK</th>
							</tr>
						</thead>
						<tbody>
							{items.map((item, index) => (
								<tr key={index} className="border-t">
									<td className="text-left">
										<strong>{item.name}</strong>
										<p className="text-xs text-muted-foreground">
											{item.ticker}
										</p>
									</td>
									<td>
										{date(item.exDate)}
										<p className="text-xs text-muted-foreground">
											{date(item.paymentDate)}
										</p>
									</td>
									<td>{item.pieces.toLocaleString('cs-CZ')}</td>
									<td>
										{money(item.grossAmount, item.currency, 2)}
										<p className="text-xs text-muted-foreground">
											{money(item.netAmount, item.currency, 2)}
										</p>
									</td>
									<td className="font-semibold">{amount(item.netAmountCzk)}</td>
								</tr>
							))}
						</tbody>
					</table>
				) : (
					<Empty>
						{dividends.items.length
							? 'Žádná dividenda neodpovídá hledání.'
							: 'Přehled neobsahuje žádné dividendy.'}
					</Empty>
				)}
			</div>
		</Panel>
	);
}
