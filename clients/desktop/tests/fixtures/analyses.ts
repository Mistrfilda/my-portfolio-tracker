import type {
	AnalysisCompany,
	AnalysisDetail,
	AnalysisPage,
} from '../../src/shared/analyses';

const generatedAt = '2026-12-20T08:30:00+01:00';
const id = (n: number) =>
	'07000000-0000-4000-8000-' + String(n).padStart(12, '0');

export function analysesFixture(): AnalysisPage {
	return {
		generatedAt,
		page: 1,
		hasMore: true,
		items: [
			'Denní přehled',
			'Portfolio, Watchlist',
			'Trhy',
			'Akcie: EXM (Example Technology)',
			'Portfolio',
			'Watchlist',
			'Denní přehled',
			'Trhy',
			'Portfolio',
			'Watchlist',
		].map((scope, index) => ({
			id: id(index + 1),
			scope,
			createdAt: '2026-12-' + (20 - index) + 'T07:15:00+01:00',
			processedAt: index ? '2026-12-' + (20 - index) + 'T07:30:00+01:00' : null,
			source: index ? 'Codex' : null,
		})),
	};
}

export function analysisFixture(): AnalysisDetail {
	const run = analysesFixture().items[1]!;
	function company(
		n: number,
		ticker: string,
		name: string,
		action: AnalysisCompany['analysis']['action'],
		fairPrice: number | null,
		metrics: Partial<AnalysisCompany['analysis']> = {},
	): AnalysisCompany {
		return {
			id: id(100 + n),
			ticker,
			name,
			type: n === 5 ? 'simple_watchlist' : n === 4 ? 'watchlist' : 'portfolio',
			analysis: {
				createdAt: run.createdAt,
				processedAt: run.processedAt,
				source: run.source,
				action,
				confidence: n === 1 ? 'high' : n < 4 ? 'medium' : 'low',
				currency: fairPrice ? 'USD' : null,
				fairPrice,
				low: fairPrice ? fairPrice - 15 : null,
				high: fairPrice ? fairPrice + 15 : null,
				assessment: null,
				marginOfSafetyPercent: null,
				snapshotPrice: null,
				dividendYieldPercent: null,
				dividendStatus: null,
				sections: [
					{
						label: 'Zdůvodnění',
						text: 'Růst předplatného vyrovnal slabší prodeje zařízení.',
					},
					{ label: 'Rizika', text: 'Nižší poptávka může zpomalit další růst.' },
				],
				...metrics,
			},
		};
	}
	return {
		generatedAt,
		run,
		sections: [
			{
				label: 'Zhodnocení portfolia',
				text: 'Největší podíl na týdenním růstu měly technologické firmy. Tři největší pozice tvoří 42 % portfolia.',
			},
			{
				label: 'Posledních 7 dní',
				text: 'Nejvíce posílil sektor technologií.',
			},
			{
				label: 'Rizika koncentrace',
				text: 'Technologie – Vysoký podíl jednoho odvětví.',
			},
		],
		companies: [
			company(6, 'ALT', 'Alpine Telecom', 'consider_selling', 63, {
				assessment: 'overvalued',
				snapshotPrice: { price: 72, currency: 'USD' },
				marginOfSafetyPercent: -14.29,
				dividendYieldPercent: 1.15,
				dividendStatus: 'at_risk',
			}),
			company(1, 'EXM', 'Example Technology', 'hold', 125, {
				assessment: 'fairly_valued',
				snapshotPrice: { price: 125, currency: 'USD' },
				marginOfSafetyPercent: 0,
				dividendYieldPercent: 3.25,
				dividendStatus: 'stable',
				sections: [
					{
						label: 'Zdůvodnění',
						text: 'Zisk z předplatného vyvažuje slabší prodeje zařízení.',
					},
					{
						label: 'Ocenění',
						text: 'Při ceně 125 USD se akcie obchoduje poblíž férové hodnoty.',
					},
					{ label: 'Dividendy', text: 'Výnos 3,25 % pokrývá volné cash flow.' },
					{
						label: 'Růstové faktory',
						text: 'Předplatné meziročně vzrostlo o +12 %.',
					},
					{ label: 'Rizika', text: 'Prodej zařízení meziročně klesl o 5 %.' },
				],
			}),
			company(2, 'NTH', 'North Bank', 'add_more', 82, {
				assessment: 'undervalued',
				snapshotPrice: { price: 65.6, currency: 'USD' },
				marginOfSafetyPercent: 20,
				dividendYieldPercent: 5.2,
				dividendStatus: 'growing',
			}),
			company(3, 'ULS', 'Údolní logistická společnost', 'watch_closely', 39),
			company(4, 'SRE', 'South Renewable Energy', 'consider_buying', 1240),
			company(5, 'WST', 'West Valley', 'wait', null),
		],
	};
}

export function marketFixture(): AnalysisDetail {
	return {
		generatedAt,
		run: analysesFixture().items[2]!,
		sections: [
			{ label: 'Přehled trhů', text: 'Trhy reagovaly na změnu sazeb.' },
		],
		companies: [],
	};
}
