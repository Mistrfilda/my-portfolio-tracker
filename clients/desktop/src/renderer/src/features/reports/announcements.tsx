import { useCallback, useEffect, useState, type ReactNode } from 'react';
import type { AnnouncementQuery } from '../../../../shared/insights';
import { date, money, percent } from '../dashboard/format';
import { Empty, Panel, Segments } from '../dashboard/section';
import { ReportLayout, ReportSearch } from './report-layout';
import { ReportPager } from './report-pager';
import { useResource } from './use-report';

const filters = [
	{ value: 'all', label: 'Všechny firmy' },
	{ value: 'held', label: 'V portfoliu' },
] as const;
const order = [
	{ value: 'exDate', label: 'Ex-date' },
	{ value: 'paymentDate', label: 'Výplata' },
	{ value: 'stock', label: 'Firma' },
] as const;

export function Announcements({ tabs }: { tabs: ReactNode }) {
	const [search, setSearch] = useState('');
	const [query, setQuery] = useState<AnnouncementQuery>({
		search: '',
		page: 1,
		filter: 'all',
		sort: 'exDate',
	});
	useEffect(() => {
		if (query.search === search) return;
		const timer = window.setTimeout(
			() => setQuery((current) => ({ ...current, search, page: 1 })),
			250,
		);
		return () => window.clearTimeout(timer);
	}, [search, query.search]);
	const report = useResource(
		useCallback(() => window.desktop!.reports.announcements(query), [query]),
	);
	const data = report.view?.data;
	const pager = data && (
		<ReportPager
			page={query.page}
			hasMore={data.hasMore}
			onChange={(page) => setQuery({ ...query, page })}
		/>
	);
	return (
		<ReportLayout
			title="Dividendové centrum"
			{...report}
			controls={
				<>
					{tabs}
					<Segments
						label="Společnosti"
						options={filters}
						value={query.filter}
						onChange={(filter) => setQuery({ ...query, filter, page: 1 })}
					/>
				</>
			}
		>
			<Panel
				title="Oznámené dividendy"
				description="Částky na jednu akcii v původní měně."
				actions={
					<div className="w-52">
						<ReportSearch
							value={search}
							onChange={(text) => setSearch(text.slice(0, 100))}
						/>
					</div>
				}
			>
				<div className="flex flex-wrap items-center justify-between gap-2 mb-3">
					<Segments
						label="Řazení dividend"
						options={order}
						value={query.sort}
						onChange={(sort) => setQuery({ ...query, sort, page: 1 })}
					/>
					{pager}
				</div>
				{data &&
					(data.items.length === 0 ? (
						<Empty>Pro zvolené filtry nejsou žádné dividendy.</Empty>
					) : (
						<div className="max-h-[60vh] overflow-auto">
							<table className="w-full whitespace-nowrap text-right text-xs min-[1100px]:text-sm tabular-nums [&_th]:font-medium [&_tr>*]:px-1.5 [&_tr>*]:py-3">
								<thead className="sticky top-0 bg-card text-xs text-muted-foreground">
									<tr>
										<th className="text-left">Společnost</th>
										<th>Oznámeno</th>
										<th>Ex-date</th>
										<th>Výplata</th>
										<th>Hrubá / daň</th>
										<th>Čistá</th>
									</tr>
								</thead>
								<tbody>
									{data.items.map((item) => (
										<tr key={item.id} className="border-t hover:bg-muted/40">
											<td className="text-left">
												<strong>{item.stock.ticker}</strong>
												<span className="ml-2 text-xs text-muted-foreground">
													{item.type === 'special' ? 'Mimořádná' : 'Řádná'}
												</span>
												<div
													title={item.stock.name}
													className="max-w-32 min-[1100px]:max-w-48 truncate text-xs text-muted-foreground"
												>
													{item.stock.name}
												</div>
											</td>
											<td>{date(item.declarationDate)}</td>
											<td>{date(item.exDate)}</td>
											<td>
												{item.paymentDate
													? date(item.paymentDate)
													: 'Neoznámeno'}
											</td>
											<td>
												{money(item.grossAmountPerShare, item.currency, 4)}
												<div className="text-xs text-muted-foreground">
													{percent(item.taxPercent, false)}
												</div>
											</td>
											<td className="font-semibold">
												{money(item.netAmountPerShare, item.currency, 4)}
											</td>
										</tr>
									))}
								</tbody>
							</table>
						</div>
					))}
			</Panel>
		</ReportLayout>
	);
}
