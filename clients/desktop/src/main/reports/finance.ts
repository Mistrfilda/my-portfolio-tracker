import type {
	ExpenseOverview,
	ExpenseTrend,
	WorkIncomePlan,
	ExpenseAccount,
	ExpenseTag,
	ExpenseCategory,
	ExpenseItem,
	WorkIncomeOverview,
	IncomeMonth,
	WorkReportPage,
	WorkReportHeader,
	WorkReportDetail,
	WorkProject,
	WorkEntry,
	TaxOverview,
	TaxSnapshot,
	TaxInstitution,
	TaxPayment,
	TaxDonation,
} from '../../shared/finance';
import {
	date,
	invalid,
	list,
	nullable,
	number,
	object,
	option,
	string,
	timestamp,
	uuid,
} from '../api/contracts';
import { integer } from '../dashboard/contracts';
import { flag, parseReportPage } from './contracts';

export function financeYear(value: unknown) {
	return integer(value, 2020, 2100);
}

export function financeMonth(value: unknown) {
	return integer(value, 1, 12);
}

function days(value: unknown) {
	return integer(value, 0, 31);
}

function count(value: unknown) {
	return integer(value, 0, Number.MAX_SAFE_INTEGER);
}

function tagId(value: unknown) {
	return integer(value, 1, Number.MAX_SAFE_INTEGER);
}

function text(value: unknown) {
	return typeof value === 'string' && value.length <= 65536 ? value : invalid();
}

function czk(value: unknown) {
	return option(value, ['CZK']);
}

function taxStatus(value: unknown) {
	return option(value, ['queued', 'processing', 'completed', 'failed']);
}

export function parseWorkReports(value: unknown, page: number): WorkReportPage {
	return parseReportPage(value, page, parseWorkReportHeader);
}

function series(value: unknown) {
	const entries = list(value, number, 12);
	return entries.length === 12 ? entries : invalid();
}

function parseTrend(value: unknown): ExpenseTrend {
	const data = object(value);
	return {
		months: financeMonth(data.months),
		current: series(data.current),
		previous: series(data.previous),
		investments: series(data.investments),
		previousInvestments: series(data.previousInvestments),
		categories: list(
			data.categories,
			(value) => {
				const row = object(value);
				return {
					name: string(row.name),
					amount: number(row.amount),
					change: number(row.change),
					relativeChange: nullable(row.relativeChange, number),
				};
			},
			1000,
		),
	};
}

function parsePlan(value: unknown): WorkIncomePlan {
	const data = object(value);
	const today = date(data.today);
	const workingDays = list(data.workingDays, date, 31);
	if (
		workingDays.some(
			(day, i) =>
				day < today ||
				day.slice(0, 7) !== today.slice(0, 7) ||
				(i > 0 && day <= workingDays[i - 1]!),
		)
	)
		return invalid();
	return {
		today,
		workingDays,
		calendarDays: integer(data.calendarDays, 1, 31),
		goal: nullable(data.goal, number),
		milestones: list(data.milestones, number, 100),
		hourOptions: list(data.hourOptions, (value) => integer(value, 1, 744), 100),
		hours: number(data.hours),
		hourlyRate: nullable(data.hourlyRate, number),
		amount: number(data.amount),
		updatedAt: nullable(data.updatedAt, timestamp),
	};
}

export function parseExpenseOverview(
	value: unknown,
	year: number,
	month: number | null,
): ExpenseOverview {
	const data = object(value);
	if (data.year !== year || data.month !== month) return invalid();
	return {
		generatedAt: timestamp(data.generatedAt),
		year: financeYear(data.year),
		currency: czk(data.currency),
		month: nullable(data.month, financeMonth),
		total: number(data.total),
		investments: number(data.investments),
		excludingInvestments: number(data.excludingInvestments),
		personalIncome: number(data.personalIncome),
		workIncome: number(data.workIncome),
		dividendIncome: nullable(data.dividendIncome, number),
		...(data.trend === undefined ? {} : { trend: parseTrend(data.trend) }),
		accounts: list(data.accounts, parseExpenseAccount, 1_000),
		tags: list(data.tags, parseExpenseTag, 10_000),
		categories: list(data.categories, parseExpenseCategory, 1_000),
	};
}

function parseExpenseAccount(value: unknown): ExpenseAccount {
	const data = object(value);
	return {
		name: string(data.name),
		amount: number(data.amount),
	};
}

function parseExpenseTag(value: unknown): ExpenseTag {
	const data = object(value);
	return {
		id: tagId(data.id),
		name: string(data.name),
		amount: number(data.amount),
		count: count(data.count),
	};
}

function parseExpenseCategory(value: unknown): ExpenseCategory {
	const data = object(value);
	return {
		name: string(data.name),
		amount: number(data.amount),
		items: list(data.items, parseExpenseItem, 20_000),
	};
}

function parseExpenseItem(value: unknown): ExpenseItem {
	const data = object(value);
	return {
		settled: date(data.settled),
		transaction: nullable(data.transaction, date),
		account: string(data.account),
		type: string(data.type),
		mainTag: nullable(data.mainTag, string),
		tagIds: list(data.tagIds, tagId, 1_000),
		amount: number(data.amount),
	};
}

export function parseWorkIncomeOverview(
	value: unknown,
	year: number,
): WorkIncomeOverview {
	const data = object(value);
	if (data.year !== year) return invalid();
	return {
		generatedAt: timestamp(data.generatedAt),
		year: financeYear(data.year),
		currency: czk(data.currency),
		total: number(data.total),
		hours: number(data.hours),
		currentMonth: nullable(data.currentMonth, financeMonth),
		workingDaysLeft: nullable(data.workingDaysLeft, days),
		goal: nullable(data.goal, number),
		...(data.plan === undefined ? {} : { plan: parsePlan(data.plan) }),
		...(data.previous === undefined
			? {}
			: { previous: list(data.previous, parseIncomeMonth, 12) }),
		items: list(data.items, parseIncomeMonth, 12),
	};
}

function parseIncomeMonth(value: unknown): IncomeMonth {
	const data = object(value);
	return {
		month: financeMonth(data.month),
		hours: number(data.hours),
		hourlyRate: number(data.hourlyRate),
		amount: number(data.amount),
		updatedAt: timestamp(data.updatedAt),
	};
}

function parseWorkReportHeader(value: unknown): WorkReportHeader {
	const data = object(value);
	return {
		id: uuid(data.id),
		date: date(data.date),
		updatedAt: timestamp(data.updatedAt),
		partial: flag(data.partial),
		hours: number(data.hours),
		entryCount: count(data.entryCount),
		projectCount: count(data.projectCount),
	};
}

export function parseWorkReportDetail(
	value: unknown,
	id: string,
): WorkReportDetail {
	const data = object(value);
	const report = parseWorkReportHeader(data.report);
	if (report.id !== id) return invalid();
	return {
		generatedAt: timestamp(data.generatedAt),
		report,
		from: date(data.from),
		to: date(data.to),
		standup: nullable(data.standup, text),
		warnings: list(data.warnings, text, 1_000),
		projects: list(data.projects, parseWorkProject, 1_000),
	};
}

function parseWorkProject(value: unknown): WorkProject {
	const data = object(value);
	return {
		name: string(data.name),
		client: string(data.client),
		hours: number(data.hours),
		entries: list(data.entries, parseWorkEntry, 10_000),
	};
}

function parseWorkEntry(value: unknown): WorkEntry {
	const data = object(value);
	return {
		date: date(data.date),
		task: string(data.task),
		notes: text(data.notes),
		hours: number(data.hours),
		running: flag(data.running),
		references: list(data.references, text, 500),
	};
}

export function parseTaxOverview(value: unknown, year: number): TaxOverview {
	const data = object(value);
	if (data.year !== year) return invalid();
	return {
		generatedAt: timestamp(data.generatedAt),
		year: financeYear(data.year),
		currency: czk(data.currency),
		latestStatus: nullable(data.latestStatus, taxStatus),
		processedAt: nullable(data.processedAt, timestamp),
		snapshot: nullable(data.snapshot, parseTaxSnapshot),
	};
}

function parseTaxSnapshot(value: unknown): TaxSnapshot {
	const data = object(value);
	const institutions = list(data.institutions, parseTaxInstitution, 3);
	if (institutions.length !== 3) return invalid();
	return {
		asOfDate: date(data.asOfDate),
		openYear: flag(data.openYear),
		estimatedRules: flag(data.estimatedRules),
		reserveTargetDate: nullable(data.reserveTargetDate, date),
		reserve: number(data.reserve),
		liability: number(data.liability),
		paid: number(data.paid),
		remaining: number(data.remaining),
		overpayments: number(data.overpayments),
		institutions,
		receivedIncome: number(data.receivedIncome),
		annualIncome: number(data.annualIncome),
		customForecast: flag(data.customForecast),
		expenses: number(data.expenses),
		businessBase: number(data.businessBase),
		stockProceeds: number(data.stockProceeds),
		stockBase: number(data.stockBase),
		domesticDividends: number(data.domesticDividends),
		foreignDividends: number(data.foreignDividends),
		foreignWithheld: number(data.foreignWithheld),
		deductions: number(data.deductions),
		deductibleDonations: number(data.deductibleDonations),
		taxBase: number(data.taxBase),
		healthBase: number(data.healthBase),
		socialBase: number(data.socialBase),
		payments: list(data.payments, parseTaxPayment, 10_000),
		donations: list(data.donations, parseTaxDonation, 10_000),
		warnings: list(data.warnings, text, 1_000),
	};
}

function parseTaxInstitution(value: unknown): TaxInstitution {
	const data = object(value);
	return {
		name: string(data.name),
		liability: number(data.liability),
		paid: number(data.paid),
		remaining: number(data.remaining),
		settlement: number(data.settlement),
		nextAdvance: number(data.nextAdvance),
		periodicity: string(data.periodicity),
		effectiveFrom: string(data.effectiveFrom),
	};
}

function parseTaxPayment(value: unknown): TaxPayment {
	const data = object(value);
	return {
		date: date(data.date),
		role: string(data.role),
		amount: number(data.amount),
		advance: flag(data.advance),
	};
}

function parseTaxDonation(value: unknown): TaxDonation {
	const data = object(value);
	return {
		date: nullable(data.date, date),
		recipient: text(data.recipient),
		amount: number(data.amount),
	};
}
