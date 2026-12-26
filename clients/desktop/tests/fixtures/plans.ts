import type {
	Allocation,
	InvestmentPlan,
	InvestmentPlanPage,
} from '../../src/shared/plans';

const generatedAt = '2026-12-20T08:30:00+01:00';
const id = (n: number) =>
	'06000000-0000-4000-8000-' + String(n).padStart(12, '0');

export function planFixture(): InvestmentPlan {
	const first: Allocation = {
		stockAssetName: 'Example Technology',
		stockAssetTicker: 'EXM',
		stockAssetId: '03000000-0000-4000-8000-000000000001',
		source: 'portfolio',
		exchange: 'NASDAQ',
		currency: 'USD',
		allocationAmountCzk: 20000,
		allocationPercentOfBudget: 40,
		beforePortfolioPercent: 4.2,
		projectedPortfolioPercent: 5.96,
		estimatedWholeShares: 7,
		priceUsed: 120,
		maxBuyPrice: 130,
		dataQuality: { status: 'sufficient', issues: [] },
		investmentThesis:
			'Pravidelné příjmy ze servisních smluv pomáhají krýt výplatu dividend.',
		whyNow: 'Tržní cena klesla pod střed odhadovaného rozpětí.',
		dividendSafety: {
			status: 'strong',
			dividendYieldPercent: 3.25,
			earningsPayoutRatioPercent: 52,
			cashFlowPayoutRatioPercent: 46,
			dividendHistory: 'Osm let rostoucích výplat.',
			debtAssessment: 'Čistý dluh se meziročně snížil.',
			sectorAppropriateCoverage:
				'Výplatu kryje volný peněžní tok po investicích.',
			summary: 'Firma vyplácí méně než polovinu volného peněžního toku.',
		},
		valuation: {
			assessment: 'undervalued',
			fairValueLow: 115,
			fairValueBase: 140,
			fairValueHigh: 155,
			currency: 'USD',
			method: 'DCF',
			summary: 'Odhad vychází z růstu tržeb o 4 % ročně.',
		},
		keyRisks: ['Vyšší náklady na vývoj.'],
	};
	const second: Allocation = {
		...first,
		source: 'new',
		stockAssetId: null,
		stockAssetName: 'Baltic Grid',
		stockAssetTicker: 'BLG',
		exchange: 'XETRA',
		currency: 'EUR',
		allocationAmountCzk: 15000,
		allocationPercentOfBudget: 30,
		beforePortfolioPercent: 0,
		projectedPortfolioPercent: 1.45,
		estimatedWholeShares: null,
		priceUsed: null,
		maxBuyPrice: null,
		dataQuality: {
			status: 'limited',
			issues: ['Chybí poslední závěrečná cena.'],
		},
		investmentThesis:
			'Regulované příjmy doplňují technologickou část portfolia.',
		whyNow: 'Nové tarify pokryjí část investic do sítí.',
		valuation: {
			assessment: 'uncertain',
			fairValueLow: null,
			fairValueBase: null,
			fairValueHigh: null,
			currency: null,
			method: null,
			summary: 'Spolehlivý odhad zatím chybí.',
		},
		dividendSafety: {
			...first.dividendSafety,
			status: 'acceptable',
			earningsPayoutRatioPercent: null,
			dividendYieldPercent: null,
		},
		keyRisks: ['Změna tarifů.'],
	};
	const createdAt = '2026-12-18T16:05:00+01:00';
	return {
		generatedAt,
		plan: {
			id: id(1),
			createdAt,
			processedAt: '2026-12-18T16:45:00+01:00',
			requestedAmount: { amount: 2000, currency: 'EUR' },
			budgetCzk: 50000,
			deployment: 'invest_part',
			tickers: ['EXM', 'BLG'],
		},
		processingSource: 'codex',
		analysisAsOf: createdAt,
		referenceAnalysisProcessedAt: '2026-12-15T10:00:00+01:00',
		portfolioValueCzk: 1000000,
		projectedStockPortfolioValueCzk: 1035000,
		requestedAmountToPortfolioPercent: 5,
		requestedAmountToProjectedPortfolioPercent: 4.7619,
		decision: {
			confidence: 'medium',
			summary:
				'Plán rozšiřuje stávající pozici v technologiích a přidává provozovatele distribuční sítě. Třicet procent rozpočtu zůstává v rezervě pro další výsledkovou sezónu.',
			deployAmountCzk: 35000,
			deployedPercentOfBudget: 70,
			cashReserveCzk: 15000,
			stagingPlan:
				'První nákup po zveřejnění výsledků, druhý po potvrzení nových tarifů.',
		},
		allocations: [first, second],
		portfolioImpact: {
			summary: 'Nová pozice snižuje závislost příjmů na jednom sektoru.',
			diversificationAssessment: 'improves',
			concentrationRisksAfter: ['V portfoliu převažují americké společnosti.'],
		},
		keyRisks: [
			'Pohyb kurzu dolaru vůči koruně.',
			'Vyšší sazby mohou zdražit financování.',
		],
		alternatives: [
			{
				stockAssetName: 'Northwind Industries',
				stockAssetTicker: 'NWI',
				source: 'watchlist',
				reasonRejected: 'Cena převyšuje odhad férové hodnoty.',
				watchCondition: 'Další pokles ceny při stabilní marži.',
			},
		],
	};
}

export function cashPlanFixture(): InvestmentPlan {
	const base = planFixture();
	const createdAt = '2026-12-09T12:15:00+01:00';
	return {
		...base,
		plan: {
			...base.plan,
			id: id(2),
			createdAt,
			processedAt: '2026-12-09T12:30:00+01:00',
			deployment: 'hold_cash',
			requestedAmount: { amount: 50000, currency: 'CZK' },
			tickers: [],
		},
		analysisAsOf: createdAt,
		referenceAnalysisProcessedAt: '2026-12-07T08:30:00+01:00',
		processingSource: 'manual',
		decision: {
			confidence: 'high',
			summary: 'Žádná ze sledovaných společností nesplnila podmínky pro nákup.',
			deployAmountCzk: 0,
			deployedPercentOfBudget: 0,
			cashReserveCzk: 50000,
			stagingPlan: null,
		},
		allocations: [],
		projectedStockPortfolioValueCzk: base.portfolioValueCzk,
		portfolioImpact: {
			summary: 'Složení portfolia zůstává stejné.',
			diversificationAssessment: 'neutral',
			concentrationRisksAfter: [],
		},
		keyRisks: ['Pokles kupní síly hotovosti.'],
	};
}

export function plansFixture(page = 1): InvestmentPlanPage {
	const { plan } = planFixture();
	return {
		generatedAt,
		page,
		hasMore: page === 1,
		items:
			page === 1
				? [
						{
							...plan,
							id: id(3),
							createdAt: '2026-12-19T13:40:00+01:00',
							requestedAmount: { amount: 35000, currency: 'CZK' },
							budgetCzk: 35000,
							processedAt: null,
							deployment: null,
							tickers: [],
						},
						plan,
						cashPlanFixture().plan,
						...Array.from({ length: 7 }, (_, i) => ({
							...plan,
							id: id(4 + i),
							createdAt: '2026-11-' + (28 - i * 3) + 'T10:00:00+01:00',
							processedAt: '2026-11-' + (28 - i * 3) + 'T10:20:00+01:00',
							requestedAmount: {
								amount: 30000 + i * 5000,
								currency: 'CZK' as const,
							},
							budgetCzk: 30000 + i * 5000,
							deployment:
								i % 2 ? ('invest_part' as const) : ('invest_all' as const),
							tickers: i % 2 ? ['ENE', 'EXM'] : ['NWI'],
						})),
					]
				: [{ ...plan, id: id(11), createdAt: '2026-10-12T09:00:00+01:00' }],
	};
}
