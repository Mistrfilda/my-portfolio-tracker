import { useState } from 'react';
import type { StockResearch } from '../../../../shared/research';
import { HistoryChart } from '../dashboard/history';
import { date, percent, tint } from '../dashboard/format';
import { Empty, Panel, Segments } from '../dashboard/section';
import { price, targetChange } from './format';

const periods = [
	{ label: '1M', value: '1M' },
	{ label: '6M', value: '6M' },
	{ label: '1R', value: '1R' },
] as const;

export default function PriceHistory({ data }: { data: StockResearch }) {
	const [label, setLabel] = useState<(typeof periods)[number]['value']>('1R');
	const { currency } = data.valuation.quote;
	const since = new Date(data.generatedAt.slice(0, 10));
	since.setUTCDate(
		since.getUTCDate() - (label === '1M' ? 30 : label === '6M' ? 183 : 365),
	);
	const start = since.toISOString().slice(0, 10);
	const points = data.history.filter((point) => point.date >= start);
	const first = points[0];
	const last = points.at(-1);
	const change =
		first && last && points.length > 1
			? targetChange(last.price, first.price)
			: null;
	return (
		<Panel
			title="Vývoj ceny"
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
					<div className="flex items-center gap-3 text-sm font-medium tabular-nums">
						{price(first.price, currency)} → {price(last.price, currency)}
						<span
							className={
								'rounded-md px-2 py-1 text-xs font-semibold ' + tint(change)
							}
						>
							{percent(change)}
						</span>
					</div>
					<HistoryChart
						description={'Vývoj ceny akcie v ' + currency}
						range={{ label, currency, points }}
					/>
				</>
			) : (
				<Empty>Pro zvolené období není dost cenových záznamů.</Empty>
			)}
		</Panel>
	);
}
