import { useState } from 'react';
import type { DividendCalendar } from '../../../../shared/reports';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import { date, money } from '../dashboard/format';
import { Empty, Panel } from '../dashboard/section';
import { normalize } from '../stocks/filter';
import { ReportSearch } from './report-layout';

export function DividendEvents({
	data,
	names,
	selected,
}: {
	data: DividendCalendar;
	names: string[];
	selected?: number;
}) {
	const outlook = selected === undefined;
	const entries = data.months.flatMap((month, index) => {
		if (!outlook && index !== selected) return [];
		return month.items
			.filter((item) => !outlook || item.expected)
			.sort(
				(a, b) =>
					(a.date ?? 'z').localeCompare(b.date ?? 'z') ||
					a.name.localeCompare(b.name, 'cs-CZ'),
			)
			.map((item) => ({ ...item, month: index }));
	});
	if (!entries.length)
		return (
			<Empty>
				{outlook
					? 'Pro tento rok nejsou žádné další očekávané dividendy.'
					: 'V tomto měsíci nejsou žádné dividendy.'}
			</Empty>
		);
	return (
		<ul className="divide-y" aria-live="polite">
			{entries.map((item, index) => (
				<li
					key={index}
					className="grid grid-cols-[7rem_minmax(0,1fr)_7rem_8rem] items-center gap-3 py-3 text-sm first:pt-0 last:pb-0"
				>
					<span className="text-muted-foreground">
						{item.date ? date(item.date) : names[item.month]}
					</span>
					<span className="font-medium">{item.name}</span>
					<Badge
						variant="secondary"
						className={cn(
							'justify-self-start rounded-md text-xs',
							!item.date
								? 'bg-warning/10 text-warning'
								: item.expected
									? 'bg-primary/10 text-primary'
									: 'bg-positive/10 text-positive',
						)}
					>
						{!item.date
							? 'Odhad'
							: item.expected
								? 'Oznámeno'
								: data.basis === 'exDate'
									? 'Nárok'
									: 'Vyplaceno'}
					</Badge>
					<span className="text-right font-semibold tabular-nums">
						{money(item.amount, 'CZK', 2)}
					</span>
				</li>
			))}
		</ul>
	);
}

export function DividendHistory({
	data,
	names,
}: {
	data: DividendCalendar;
	names: string[];
}) {
	const [query, setQuery] = useState('');
	const [period, setPeriod] = useState('');
	const term = normalize(query.trim());
	const records = data.records.filter((record) => {
		const selectedDate = record[data.basis];
		return (
			(!period ||
				(selectedDate ? selectedDate.slice(5, 7) : 'unknown') === period) &&
			normalize(record.stock.name + ' ' + record.stock.ticker).includes(term)
		);
	});
	return (
		<Panel
			title="Historie a oznámené nároky"
			caption={records.length + ' z ' + data.records.length}
			description="Celkové částky za držené akcie v měně záznamu. Odhady nejsou součástí historie."
		>
			<div className="mb-4 flex gap-2">
				<ReportSearch value={query} onChange={setQuery} />
				<select
					className="h-9 rounded-lg border bg-card px-3 text-sm"
					aria-label="Měsíc dividend"
					value={period}
					onChange={(event) => setPeriod(event.target.value)}
				>
					<option value="">Všechny měsíce</option>
					{names.map((name, i) => (
						<option key={name} value={String(i + 1).padStart(2, '0')}>
							{name}
						</option>
					))}
					{data.unknownDate > 0 && (
						<option value="unknown">Bez data výplaty</option>
					)}
				</select>
			</div>
			{records.length ? (
				<div className="overflow-x-auto">
					<table className="w-full text-right text-sm tabular-nums">
						<caption className="sr-only">
							Dividendové nároky za rok {data.year}
						</caption>
						<thead className="text-xs text-muted-foreground">
							<tr className="[&>th]:pb-2 [&>th]:font-medium">
								<th className="text-left">Společnost</th>
								<th>Ks</th>
								<th className={data.basis === 'exDate' ? 'text-primary' : ''}>
									Ex-date
								</th>
								<th
									className={data.basis === 'paymentDate' ? 'text-primary' : ''}
								>
									Výplata
								</th>
								<th>Hrubá částka</th>
								<th>Čistá částka</th>
							</tr>
						</thead>
						<tbody className="divide-y border-t">
							{records.map((record) => (
								<tr
									key={record.id}
									className="[&>td]:pl-3 [&>td]:whitespace-nowrap"
								>
									<th scope="row" className="max-w-36 py-3 text-left">
										<span className="flex flex-wrap items-baseline gap-1">
											{record.stock.ticker}
											{record.type === 'special' && (
												<Badge variant="secondary">Mimořádná</Badge>
											)}
											{record.reinvested && (
												<Badge variant="secondary">Reinvestováno</Badge>
											)}
										</span>
										<span
											className="mt-1 block truncate text-xs font-normal text-muted-foreground"
											title={record.stock.name}
										>
											{record.stock.name}
										</span>
									</th>
									<td>{record.piecesHeldAtExDate}</td>
									<td>{date(record.exDate)}</td>
									<td>{date(record.paymentDate)}</td>
									<td className="text-muted-foreground">
										{money(record.grossAmount, record.currency, 2)}
									</td>
									<td className="font-semibold">
										{money(record.netAmount, record.currency, 2)}
									</td>
								</tr>
							))}
						</tbody>
					</table>
				</div>
			) : (
				<Empty>
					{data.records.length
						? 'Výběru neodpovídají žádné nároky.'
						: 'V tomto roce nemáte evidované dividendové nároky.'}
				</Empty>
			)}
		</Panel>
	);
}
