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
	): AnalysisCompany {
		return {
			id: id(100 + n),
			ticker,
			name,
			type: n <= 3 ? 'portfolio' : 'simple_watchlist',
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
				sections: [
					{
						label: 'Zdůvodnění',
						text: 'Růst předplatného vyrovnal slabší prodeje zařízení.',
					},
					{ label: 'Rizika', text: 'Nižší poptávka může zpomalit další růst.' },
				],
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
			company(1, 'EXM', 'Example Technology', 'hold', 125),
			company(2, 'NTH', 'North Bank', 'add_more', 82),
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
