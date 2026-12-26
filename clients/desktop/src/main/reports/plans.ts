import type {
	Allocation,
	InvestmentPlan,
	InvestmentPlanHeader,
	InvestmentPlanPage,
} from '../../shared/plans';
import {
	currency,
	invalid,
	list,
	nullable,
	number,
	object,
	option,
	positive,
	string,
	timestamp,
	uuid,
} from '../api/contracts';
import { integer } from '../dashboard/contracts';
import { parseReportPage } from './contracts';

function nonNegative(value: unknown) {
	const n = number(value);
	return n >= 0 ? n : invalid();
}

function share(value: unknown) {
	const n = nonNegative(value);
	return n <= 100 ? n : invalid();
}

function narrative(value: unknown): string {
	return typeof value === 'string' &&
		value.length > 0 &&
		value.length <= 2 * 1024 * 1024
		? value
		: invalid();
}

function optionalText(value: unknown) {
	return value === '' ? null : nullable(value, narrative);
}

function header(input: unknown): InvestmentPlanHeader {
	const data = object(input);
	const amount = object(data.requestedAmount);
	const tickers = list(data.tickers, string, 3);
	const budget = {
		id: uuid(data.id),
		createdAt: timestamp(data.createdAt),
		requestedAmount: {
			amount: positive(amount.amount),
			currency: currency(amount.currency),
		},
		budgetCzk: positive(data.budgetCzk),
		tickers,
	};
	if (data.processedAt === null) {
		if (data.deployment !== null || tickers.length) return invalid();
		return { ...budget, processedAt: null, deployment: null };
	}
	const deployment = option(data.deployment, [
		'invest_all',
		'invest_part',
		'hold_cash',
	]);
	if (
		(deployment === 'hold_cash' && tickers.length) ||
		new Set(tickers.map((ticker) => ticker.trim().toUpperCase())).size !==
			tickers.length
	)
		return invalid();
	return { ...budget, processedAt: timestamp(data.processedAt), deployment };
}

export function parseInvestmentPlans(
	input: unknown,
	page: number,
): InvestmentPlanPage {
	return parseReportPage(input, page, header);
}

function company(data: Record<string, unknown>) {
	return {
		stockAssetName: string(data.stockAssetName),
		stockAssetTicker: string(data.stockAssetTicker),
		source: option(data.source, ['portfolio', 'watchlist', 'new']),
	};
}

function valuation(input: unknown): Allocation['valuation'] {
	const data = object(input);
	const assessment = option(data.assessment, [
		'undervalued',
		'fairly_valued',
		'overvalued',
		'uncertain',
	]);
	const fairValueLow = nullable(data.fairValueLow, positive);
	const fairValueBase = nullable(data.fairValueBase, positive);
	const fairValueHigh = nullable(data.fairValueHigh, positive);
	const unit = nullable(data.currency, currency);
	const method = nullable(data.method, narrative);
	if (fairValueBase === null) {
		if (
			assessment !== 'uncertain' ||
			fairValueLow !== null ||
			fairValueHigh !== null ||
			unit !== null ||
			method !== null
		)
			return invalid();
	} else if (
		fairValueLow === null ||
		fairValueHigh === null ||
		!unit ||
		!method ||
		fairValueLow > fairValueBase ||
		fairValueBase > fairValueHigh
	)
		return invalid();
	return {
		assessment,
		fairValueLow,
		fairValueBase,
		fairValueHigh,
		currency: unit,
		method,
		summary: narrative(data.summary),
	};
}

function allocation(input: unknown): Allocation {
	const data = object(input);
	const identity = company(data);
	const stockAssetId = nullable(data.stockAssetId, uuid);
	if ((identity.source === 'new') !== (stockAssetId === null)) return invalid();
	const quality = object(data.dataQuality);
	const safety = object(data.dividendSafety);
	return {
		...identity,
		stockAssetId,
		exchange: optionalText(data.exchange),
		currency: currency(data.currency),
		allocationAmountCzk: positive(data.allocationAmountCzk),
		allocationPercentOfBudget: share(data.allocationPercentOfBudget),
		beforePortfolioPercent: number(data.beforePortfolioPercent),
		projectedPortfolioPercent: number(data.projectedPortfolioPercent),
		estimatedWholeShares: nullable(data.estimatedWholeShares, (v) =>
			integer(v, 1, Number.MAX_SAFE_INTEGER),
		),
		priceUsed: nullable(data.priceUsed, positive),
		maxBuyPrice: nullable(data.maxBuyPrice, positive),
		dataQuality: {
			status: option(quality.status, ['sufficient', 'limited']),
			issues: list(quality.issues, narrative, 3),
		},
		investmentThesis: narrative(data.investmentThesis),
		whyNow: narrative(data.whyNow),
		dividendSafety: {
			status: option(safety.status, ['strong', 'acceptable']),
			dividendYieldPercent: nullable(safety.dividendYieldPercent, nonNegative),
			earningsPayoutRatioPercent: nullable(
				safety.earningsPayoutRatioPercent,
				nonNegative,
			),
			cashFlowPayoutRatioPercent: nullable(
				safety.cashFlowPayoutRatioPercent,
				nonNegative,
			),
			dividendHistory: narrative(safety.dividendHistory),
			debtAssessment: narrative(safety.debtAssessment),
			sectorAppropriateCoverage: narrative(safety.sectorAppropriateCoverage),
			summary: narrative(safety.summary),
		},
		valuation: valuation(data.valuation),
		keyRisks: list(data.keyRisks, narrative, 3),
	};
}

// The plan importer permits rounding differences of up to one CZK.
const tolerance = 1;

export function parseInvestmentPlan(
	input: unknown,
	id: string,
): InvestmentPlan {
	const data = object(input);
	const plan = header(data.plan);
	if (plan.id !== id || plan.deployment === null) return invalid();
	const decision = object(data.decision);
	const deployAmountCzk = nonNegative(decision.deployAmountCzk);
	const cashReserveCzk = nonNegative(decision.cashReserveCzk);
	const allocations = list(data.allocations, allocation, 3);
	const total = allocations.reduce(
		(sum, item) => sum + item.allocationAmountCzk,
		0,
	);
	if (
		allocations.length !== plan.tickers.length ||
		allocations.some(
			(item, index) =>
				item.stockAssetTicker !== plan.tickers[index] ||
				item.allocationAmountCzk > plan.budgetCzk,
		) ||
		deployAmountCzk > plan.budgetCzk ||
		cashReserveCzk > plan.budgetCzk ||
		Math.abs(deployAmountCzk + cashReserveCzk - plan.budgetCzk) > tolerance ||
		Math.abs(deployAmountCzk - total) > tolerance ||
		(plan.deployment === 'hold_cash' && deployAmountCzk > tolerance) ||
		(plan.deployment === 'invest_all' &&
			(!deployAmountCzk || cashReserveCzk > tolerance)) ||
		(plan.deployment === 'invest_part' &&
			(deployAmountCzk <= tolerance || cashReserveCzk <= tolerance))
	)
		return invalid();

	const impact = object(data.portfolioImpact);
	return {
		generatedAt: timestamp(data.generatedAt),
		plan,
		analysisAsOf: timestamp(data.analysisAsOf),
		referenceAnalysisProcessedAt: nullable(
			data.referenceAnalysisProcessedAt,
			timestamp,
		),
		processingSource: option(data.processingSource, [
			'manual',
			'gemini',
			'codex',
		]),
		portfolioValueCzk: positive(data.portfolioValueCzk),
		requestedAmountToPortfolioPercent: nonNegative(
			data.requestedAmountToPortfolioPercent,
		),
		requestedAmountToProjectedPortfolioPercent: share(
			data.requestedAmountToProjectedPortfolioPercent,
		),
		projectedStockPortfolioValueCzk: nonNegative(
			data.projectedStockPortfolioValueCzk,
		),
		decision: {
			confidence: option(decision.confidence, ['low', 'medium', 'high']),
			summary: narrative(decision.summary),
			deployAmountCzk,
			deployedPercentOfBudget: share(decision.deployedPercentOfBudget),
			cashReserveCzk,
			stagingPlan: optionalText(decision.stagingPlan),
		},
		allocations,
		portfolioImpact: {
			summary: narrative(impact.summary),
			diversificationAssessment: option(impact.diversificationAssessment, [
				'improves',
				'neutral',
				'worsens',
			]),
			concentrationRisksAfter: list(
				impact.concentrationRisksAfter,
				narrative,
				5,
			),
		},
		keyRisks: list(data.keyRisks, narrative, 5),
		alternatives: list(
			data.alternatives,
			(value) => {
				const item = object(value);
				return {
					...company(item),
					reasonRejected: narrative(item.reasonRejected),
					watchCondition: narrative(item.watchCondition),
				};
			},
			3,
		),
	};
}
