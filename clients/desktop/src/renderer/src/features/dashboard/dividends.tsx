import { useState } from 'react';
import { ArrowRight } from 'lucide-react';
import { Link } from 'react-router';
import type {
	CompanyDividend,
	DashboardSummary,
	PortfolioDividend,
} from '../../../../shared/dashboard';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { date, money, percent, tint } from './format';
import { DataIssue, Empty, Panel, Segments } from './section';
import type { DashboardSection } from './use-dashboard';

export function DividendSummary({
	dividends,
}: {
	dividends: DashboardSummary['dividends'];
}) {
	const years = [...dividends.byYear].sort((a, b) => b.year - a.year);
	const forecast = dividends.remainingForecast;
	return (
		<>
			{years.length ? (
				<>
					<p className="mb-3 text-xs text-muted-foreground">
						Čisté dividendy včetně oznámených nároků a změna oproti celému
						předchozímu roku
					</p>
					<dl className="grid grid-cols-3 gap-3 xl:grid-cols-5 2xl:grid-cols-6">
						{years.map(({ year, netAmount, grossAmount }, index) => {
							const previous = years[index + 1];
							const growth =
								previous && previous.year === year - 1 && previous.netAmount > 0
									? (netAmount / previous.netAmount - 1) * 100
									: null;
							return (
								<div
									key={year}
									className="rounded-xl bg-muted/60 p-3 tabular-nums"
								>
									<dt className="flex flex-wrap items-center justify-between gap-1 text-sm font-semibold text-muted-foreground">
										{year}
										{growth !== null && (
											<span
												className={cn(
													'rounded-md px-1.5 py-0.5 text-xs',
													tint(growth),
												)}
												title={'Oproti roku ' + (year - 1)}
											>
												{percent(growth, true, 1)}
											</span>
										)}
									</dt>
									<dd className="mt-2 text-lg font-semibold tracking-tight">
										{money(netAmount)}
									</dd>
									<dd className="mt-1 text-xs text-muted-foreground">
										Hrubá {money(grossAmount)}
									</dd>
								</div>
							);
						})}
					</dl>
				</>
			) : (
				<Empty>Zatím nemáte evidované dividendy.</Empty>
			)}
			<p className="mt-3 text-sm text-muted-foreground">
				{forecast ? (
					<>
						Očekávané čisté dividendy do konce roku {forecast.year}{' '}
						<strong className="font-semibold text-primary">
							{money(forecast.netAmount)}
						</strong>{' '}
						<span className="text-xs">
							· před zdaněním {money(forecast.grossAmount)}
						</span>
					</>
				) : (
					'Pro aktuální rok není připravený odhad.'
				)}
			</p>
		</>
	);
}

const windows = [
	{ value: 'recent', label: 'Poslední a oznámené' },
	{ value: 'previous', label: 'Před rokem' },
] as const;

export function RecentDividends({
	section,
	lastYear,
	dividends,
}: {
	section: DashboardSection<PortfolioDividend[]>;
	lastYear: DashboardSection<CompanyDividend[]>;
	dividends?: DashboardSummary['dividends'];
}) {
	const [window, setWindow] = useState<'recent' | 'previous'>('recent');
	const recent = window === 'recent';
	const current = recent ? section : lastYear;
	const unit = recent ? '' : ' / akcie';
	return (
		<Panel
			title="Dividendy"
			actions={
				<Button variant="ghost" size="sm" asChild className="text-primary">
					<Link to="/dividends">
						Dividendové centrum <ArrowRight aria-hidden="true" />
					</Link>
				</Button>
			}
			caption={
				<Badge variant="secondary" className="rounded-md text-primary">
					Ex-date
				</Badge>
			}
			collapsible
		>
			{dividends && <DividendSummary dividends={dividends} />}
			<div className="mt-4 space-y-3">
				<Segments
					label="Období dividend"
					options={windows}
					value={window}
					onChange={setWindow}
				/>
				<p className="text-xs text-muted-foreground">
					{recent
						? 'Vašich posledních 8 nároků v původní měně podle ex-date'
						: 'Události společností na jednu akcii v původní měně. Částky nezohledňují počet vašich akcií.'}
				</p>
				{current.issue && (
					<DataIssue issue={current.issue} stale={current.data !== null} />
				)}
				{current.data &&
					(current.data.length ? (
						<div className="overflow-x-auto">
							<table className="w-full text-right text-sm tabular-nums">
								<caption className="sr-only">
									{recent
										? 'Osobní dividendové nároky'
										: 'Dividendy společností na akcii'}
								</caption>
								<thead className="text-xs text-muted-foreground">
									<tr>
										<th className="pb-2 text-left font-medium">Společnost</th>
										<th className="px-3 pb-2 font-medium">Ex-date / výplata</th>
										<th className="px-3 pb-2 font-medium">
											Hrubá částka{unit}
										</th>
										<th className="pb-2 font-medium">Čistá částka{unit}</th>
									</tr>
								</thead>
								<tbody className="divide-y border-t">
									{current.data.map((item) => {
										const personal = 'grossAmount' in item;
										return (
											<tr key={item.id}>
												<th scope="row" className="max-w-48 py-3 text-left">
													<span className="font-semibold">
														{item.stock.ticker}
													</span>
													<p
														className="mt-1 truncate text-xs font-normal text-muted-foreground"
														title={item.stock.name}
													>
														{item.stock.name}
													</p>
												</th>
												<td className="whitespace-nowrap px-3 py-3">
													<p>{date(item.exDate)}</p>
													<p className="mt-1 text-xs text-muted-foreground">
														{item.paymentDate
															? date(item.paymentDate)
															: 'Výplata neoznámena'}
													</p>
												</td>
												<td className="whitespace-nowrap px-3 py-3 text-muted-foreground">
													{money(
														personal
															? item.grossAmount
															: item.grossAmountPerShare,
														item.currency,
														personal ? 2 : 4,
													)}
												</td>
												<td className="whitespace-nowrap py-3 font-semibold">
													<p>
														{money(
															personal
																? item.netAmount
																: item.netAmountPerShare,
															item.currency,
															personal ? 2 : 4,
														)}
													</p>
													{personal && item.reinvested && (
														<Badge
															variant="secondary"
															className="mt-1 text-[10px]"
														>
															Reinvestováno
														</Badge>
													)}
												</td>
											</tr>
										);
									})}
								</tbody>
							</table>
						</div>
					) : (
						<Empty>
							{recent
								? 'Zatím nemáte žádné dividendové záznamy.'
								: 'V tomto období nejsou žádné dividendy.'}
						</Empty>
					))}
			</div>
		</Panel>
	);
}
