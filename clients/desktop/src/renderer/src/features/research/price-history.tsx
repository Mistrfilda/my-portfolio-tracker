import { useState } from 'react';
import type { Currency } from '../../../../shared/dashboard';
import { HistoryChart } from '../dashboard/history';
import { date, percent, tint, unitPrice } from '../dashboard/format';
import { Empty, Panel, Segments } from '../dashboard/section';
import { targetChange } from './format';

const periods = [
	{ label: '1M', value: '1M' },
	{ label: '6M', value: '6M' },
	{ label: '1R', value: '1R' },
] as const;

export default function PriceHistory({
	ticker,
	currency,
	generatedAt,
	history,
	description,
}: {
	ticker?: string;
	currency: Currency;
	generatedAt: string;
	history: { date: string; price: number }[];
	description: string;
}) {
	const [label, setLabel] = useState<(typeof periods)[number]['value']>('1R');
	const since = new Date(generatedAt.slice(0, 10));
	since.setUTCDate(
		since.getUTCDate() - (label === '1M' ? 30 : label === '6M' ? 183 : 365),
	);
	const start = since.toISOString().slice(0, 10);
	const points = history.filter((point) => point.date >= start);
	const first = points[0];
	const last = points.at(-1);
	const change =
		first && last && points.length > 1
			? targetChange(last.price, first.price)
			: null;
	return (
		<Panel
			title={ticker ? 'Vývoj ceny · ' + ticker : 'Vývoj ceny'}
			caption={
				first && last ? date(first.date) + ' – ' + date(last.date) : undefined
			}
			actions={
				<Segments
					label="Období grafu"
					value={label}
					options={periods}
					onChange={setLabel}
				/>
			}
		>
			{first && last && points.length > 1 ? (
				<>
					<div className="flex flex-wrap items-center gap-3 text-sm font-medium tabular-nums">
						{unitPrice(first.price, currency)} →{' '}
						{unitPrice(last.price, currency)}
						<span
							className={
								'rounded-md px-2 py-1 text-xs font-semibold ' + tint(change)
							}
						>
							{percent(change)}
						</span>
					</div>
					<HistoryChart
						description={description}
						range={{ label, currency, points }}
					/>
				</>
			) : (
				<Empty>Pro zvolené období není dost cenových záznamů.</Empty>
			)}
		</Panel>
	);
}
