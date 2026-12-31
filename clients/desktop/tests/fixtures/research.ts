import type {
	StockResearch,
	StockWatchlist,
	StockValuations,
	Valuation,
	Estimate,
} from '../../src/shared/research';

const generatedAt = '2026-12-18T18:45:00+01:00';
const id = (n: number) =>
	'03000000-0000-4000-8000-' + String(n).padStart(12, '0');

export function valuationsFixture(): StockValuations {
	const items: Valuation[] = (
		[
			['Example Technology', 'EXM', 'NASDAQ', 'USD', 125, 150, 82],
			['Česká energie', 'ENE', 'PSE', 'CZK', 850, 875, 65],
			['Northwind Industries', 'NWI', 'NYSE', 'USD', 205, 155, 42],
			['Solaris Group', 'SOL', 'XETRA', 'EUR', 80, null, 56],
			['Central Logistics', 'CGL', 'LSE', 'GBP', 48, 56, 71],
		] as const
	).map(
		(
			[name, ticker, exchange, currency, current, fairPrice, dividendScore],
			i,
		) => {
			const quote = {
				stock: { id: id(i + 1), name, ticker },
				exchange,
				currency,
				price: current,
				pricedAt: '2026-12-18T16:30:00Z',
			};
			const amount = (offset: number): Estimate | null =>
				fairPrice === null ? null : { currency, price: fairPrice + offset };
			const marginPercent =
				fairPrice === null ? null : (fairPrice / current - 1) * 100;
			return {
				quote,
				consensus: amount(-4),
				analysts: amount(i === 0 ? 2 : 4),
				ai: i === 0 ? amount(6) : null,
				validModels: fairPrice === null ? 0 : 4,
				totalModels: 6,
				fairPrice,
				marginPercent,
				status:
					marginPercent === null
						? 'unknown'
						: marginPercent > 10
							? 'undervalued'
							: marginPercent < -10
								? 'overvalued'
								: 'fair',
				confidence: 'Střední spolehlivost',
				dividendScore,
				dividendStatus: 'Bezpečná',
			};
		},
	);
	return { generatedAt, items };
}

export function watchlistFixture(): StockWatchlist {
	const catalog = valuationsFixture().items.map((row) => row.quote);
	return {
		generatedAt,
		catalog,
		items: [
			{
				id: id(21),
				name: 'Example Technology',
				ticker: 'EXM',
				target: 100,
				currency: 'USD',
				quotes: [catalog[0]!],
			},
			{
				id: id(22),
				name: 'Česká energie',
				ticker: 'ENE',
				target: 900,
				currency: 'CZK',
				quotes: [catalog[1]!],
			},
			{
				id: id(23),
				name: 'Northwind Industries',
				ticker: 'NWI',
				target: 190,
				currency: 'USD',
				quotes: [
					catalog[2]!,
					{
						...catalog[2]!,
						stock: { ...catalog[2]!.stock, id: id(12) },
						exchange: 'NASDAQ',
						price: 210,
					},
				],
			},
			{
				id: id(24),
				name: 'Pacific Foods',
				ticker: 'PAC',
				target: 60,
				currency: 'EUR',
				quotes: [],
			},
			{
				id: id(25),
				name: 'Atlas',
				ticker: 'ATL',
				target: null,
				currency: null,
				quotes: [],
			},
		],
	};
}

export function researchFixture(): StockResearch {
	const valuation = valuationsFixture().items[0]!;
	const createdAt = '2026-12-15T13:00:00Z';
	return {
		generatedAt,
		valuation,
		industry: 'Technologie',
		isin: 'US0000000001',
		pieces: 10,
		purchases: [
			{ date: '2026-05-04', price: 100, pieces: 4 },
			{ date: '2026-06-02', price: 120, pieces: 6 },
		],
		netDividends: 24,
		history: Array.from({ length: 220 }, (_, index) => ({
			date: new Date(Date.UTC(2026, 11, 18) - (219 - index) * 86400000)
				.toISOString()
				.slice(0, 10),
			price:
				index === 219
					? 125
					: 99 +
						index / 9 +
						Math.sin(index / 6) * 3 +
						Math.sin(index / 22) * 4 +
						Math.cos(index * 1.3),
		})),
		dividends: [
			{
				id: id(9),
				stock: valuation.quote.stock,
				currency: 'USD',
				exDate: '2026-12-10',
				paymentDate: '2026-12-24',
				grossAmountPerShare: 1.75,
				netAmountPerShare: 1.49,
			},
		],
		importedAt: createdAt,
		valuationNotes: [],
		dividendNotes: [
			'Udržitelný výplatní poměr 35 %',
			'Volné cash flow je kladné',
			'Nízké zadlužení 26 %',
		],
		models: [
			{
				label: 'Free Cash Flow',
				purpose: 'price',
				availability: 'available',
				price: { price: 152, currency: 'USD' },
				value: null,
				unit: '×',
				reason: null,
				description: 'Odhad podle volného cash flow.',
			},
			{
				label: 'Dividendový diskontní model',
				purpose: 'price',
				availability: 'missing_data',
				price: null,
				value: null,
				unit: '×',
				reason: 'Chybí očekávaná dividenda.',
				description: null,
			},
			{
				label: 'Grahamovo číslo',
				purpose: 'reference',
				availability: 'available',
				price: { price: 128, currency: 'USD' },
				value: null,
				unit: '×',
				reason: null,
				description: null,
			},
			{
				label: 'Návratnost kapitálu',
				purpose: 'diagnostic',
				availability: 'available',
				price: null,
				value: 15.5,
				unit: '%',
				reason: null,
				description: null,
			},
		],
		analyses: [
			{
				createdAt,
				processedAt: '2026-12-15T13:10:00Z',
				source: 'Codex',
				action: 'watch_closely',
				confidence: 'medium',
				currency: 'USD',
				fairPrice: 156,
				low: 133,
				high: 172,
				assessment: 'undervalued',
				marginOfSafetyPercent: 12.5,
				snapshotPrice: { price: 136.5, currency: 'USD' },
				dividendYieldPercent: 3.25,
				dividendStatus: 'growing',
				sections: [
					{
						label: 'Shrnutí',
						text: 'Tržby z předplatného rostou a provozní marže se po dvou slabších čtvrtletích stabilizovala.',
					},
					{
						label: 'Rizika',
						text: 'Náklady na infrastrukturu mohou omezit růst volného cash flow.',
					},
				],
			},
			{
				createdAt: '2026-06-05T13:00:00Z',
				processedAt: null,
				source: null,
				action: null,
				confidence: null,
				currency: null,
				fairPrice: null,
				low: null,
				high: null,
				assessment: null,
				marginOfSafetyPercent: null,
				snapshotPrice: null,
				dividendYieldPercent: null,
				dividendStatus: null,
				sections: [{ label: 'Zdůvodnění', text: 'Starší rozbor <b>EXM</b>' }],
			},
		],
	};
}
