import type {
	ClosedPortfolio,
	ClosedHolding,
	DividendCalendar,
	DividendBasis,
	ExchangeRatesMode,
	DividendRecord,
	SystemOverview,
} from '../../src/shared/reports';

const generatedAt = '2026-10-25T12:00:00+01:00';

export function systemOverviewFixture(): SystemOverview {
	return {
		generatedAt,
		priceTotal: 32,
		priceCount: 32,
		dividendTotal: 24,
		dividendCount: 22,
		valuationTotal: 31,
		valuationCount: 31,
		analystTargetCount: null,
		twelveDataUpdatedAt: '2026-10-23T22:35:03+02:00',
		pseUpdatedAt: '2026-10-23T22:28:14+02:00',
		puppeteerUpdatedAt: '2026-10-23T22:45:03+02:00',
		dividendsUpdatedAt: '2026-10-25T06:06:00+01:00',
		valuationsUpdatedAt: null,
		cnbCurrencyCount: 10,
		ecbCurrencyCount: 0,
		cryptoPriceCount: 4,
		industryCount: 21,
		monitoringEnabledAt: '2026-09-24T16:02:24+02:00',
		expenseTagsProcessedAt: '2026-10-02T00:00:32+02:00',
		phpDeployVersion: '1.426',
		nginxDeployVersion: '1.414',
	};
}

export function salesFixture(
	year: number | null = null,
	rates: ExchangeRatesMode = 'closing',
): ClosedPortfolio {
	const rows: ClosedHolding[] = (
		[
			['Example Technology', 'EXM', 2026, 40, 100, 138, 2410],
			['Česká energie', 'ENE', 2025, 65, 75, 89, 1275],
			['Northwind Industries', 'NWI', 2026, 15, 210, 170, 850],
		] as const
	).map((values) => {
		const [name, ticker, year, pieces, purchasePrice, salePrice, dividends] =
			values;
		const purchaseDate = year - 1 + '-03-20';
		const saleDate = year + '-03-20';
		const brokerCost = purchasePrice * pieces;
		const brokerProceeds = salePrice * pieces;
		const cost = brokerCost * (rates === 'historical' ? 21 : 22);
		const proceeds = brokerProceeds * 22;
		const gain = proceeds - cost;
		const result = gain + dividends;
		return {
			stock: { id: ticker, ticker, name },
			currency: 'USD',
			pieces,
			lastSale: saleDate,
			totals: {
				cost,
				proceeds,
				gain,
				dividends,
				result,
				returnPercent: (result / cost) * 100,
			},
			sales: [
				{
					id: 'sale-' + ticker,
					purchaseDate,
					saleDate,
					holdingDays: 365,
					pieces,
					purchasePrice,
					salePrice,
					broker: ticker === 'EXM' ? 'Broker A' : 'Broker B',
					brokerCurrency: 'USD',
					brokerCost,
					brokerProceeds,
					costCzk: cost,
					proceedsCzk: proceeds,
					gainCzk: gain,
				},
			],
		};
	});
	const yearlyGains = [2026, 2025].map((year) => ({
		year,
		gain: rows
			.filter((row) => row.lastSale.startsWith(String(year)))
			.reduce((sum, row) => sum + row.totals.gain, 0),
	}));
	const items = rows.filter(
		(row) => year === null || row.lastSale.startsWith(String(year)),
	);
	const totals = {
		cost: 0,
		proceeds: 0,
		gain: 0,
		dividends: 0,
		result: 0,
		returnPercent: null as number | null,
	};
	for (const { totals: row } of items) {
		if (year !== null) {
			row.result = row.gain;
			row.returnPercent = (row.gain / row.cost) * 100;
		}
		totals.cost += row.cost;
		totals.proceeds += row.proceeds;
		totals.gain += row.gain;
		totals.dividends += row.dividends;
		totals.result += row.result;
	}
	if (totals.cost) totals.returnPercent = (totals.result / totals.cost) * 100;
	return { generatedAt, year, rates, totals, yearlyGains, items };
}

export function calendarFixture(
	basis: DividendBasis = 'exDate',
): DividendCalendar {
	const amounts = [
		850, 1275, 3740, 2125, 1530, 4250, 935, 340, 2890, 2465, 3400, 5100,
	];
	const records: DividendRecord[] = [];
	const months = amounts.map((amount, index) => {
		const expected = index >= 10;
		const day = '2026-' + String(index + 1).padStart(2, '0');
		const date = day + (basis === 'exDate' ? '-04' : '-18');
		const [name, ticker] = (
			[
				['Example Technology', 'EXM'],
				['Česká energie', 'ENE'],
				['Northwind Industries', 'NWI'],
			] as const
		)[index % 3]!;
		if (index !== 11)
			records.unshift({
				id: day,
				stock: { name, ticker, id: ticker },
				exDate: day + '-04',
				paymentDate: index === 10 ? null : day + '-18',
				currency: 'CZK',
				grossAmount: Math.round(amount / 0.85),
				netAmount: amount,
				reinvested: index === 2,
				type: index === 9 ? 'special' : 'regular',
				piecesHeldAtExDate: 100,
			});
		if (index === 10 && basis === 'paymentDate')
			return { paid: 0, expected: 0, items: [] };
		return {
			paid: expected ? 0 : amount,
			expected: expected ? amount : 0,
			items: [{ name, date: index === 11 ? null : date, expected, amount }],
		};
	});
	const paid = months.reduce((sum, m) => sum + m.paid, 0);
	const previous = 17000;
	return {
		generatedAt,
		year: 2026,
		basis,
		hasForecast: true,
		paid,
		expected: months.reduce((sum, m) => sum + m.expected, 0),
		previous,
		growthPercent: (paid / previous - 1) * 100,
		missingRate: 0,
		unknownDate: basis === 'paymentDate' ? 1 : 0,
		months,
		records,
	};
}

export function calendarResponse(basis: DividendBasis = 'exDate') {
	const data = calendarFixture(basis);
	return {
		...data,
		records: data.records.map(
			({ stock, type, exDate, paymentDate, ...record }) => ({
				...record,
				dividend: { stock, type, exDate, paymentDate },
			}),
		),
	};
}
