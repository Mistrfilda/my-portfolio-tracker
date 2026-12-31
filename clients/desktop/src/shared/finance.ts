export interface ExpenseTrend {
	months: number;
	current: number[];
	previous: number[];
	investments: number[];
	previousInvestments: number[];
	categories: {
		name: string;
		amount: number;
		change: number;
		relativeChange: number | null;
	}[];
}

export interface ExpenseOverview {
	trend?: ExpenseTrend;
	generatedAt: string;
	year: number;
	currency: 'CZK';
	month: number | null;
	total: number;
	investments: number;
	excludingInvestments: number;
	personalIncome: number;
	workIncome: number;
	dividendIncome: number | null;
	accounts: ExpenseAccount[];
	tags: ExpenseTag[];
	categories: ExpenseCategory[];
}

export interface ExpenseAccount {
	name: string;
	amount: number;
}

export interface ExpenseTag {
	id: number;
	name: string;
	amount: number;
	count: number;
}

export interface ExpenseCategory {
	name: string;
	amount: number;
	items: ExpenseItem[];
}

export interface ExpenseItem {
	settled: string;
	transaction: string | null;
	account: string;
	type: string;
	mainTag: string | null;
	tagIds: number[];
	amount: number;
}

export interface WorkIncomePlan {
	today: string;
	calendarDays: number;
	workingDays: string[];
	goal: number | null;
	milestones: number[];
	hourOptions: number[];
	hours: number;
	hourlyRate: number | null;
	amount: number;
	updatedAt: string | null;
}

export interface WorkIncomeOverview {
	plan?: WorkIncomePlan;
	previous?: IncomeMonth[];
	generatedAt: string;
	year: number;
	currency: 'CZK';
	total: number;
	hours: number;
	currentMonth: number | null;
	workingDaysLeft: number | null;
	goal: number | null;
	items: IncomeMonth[];
}

export interface IncomeMonth {
	month: number;
	hours: number;
	hourlyRate: number;
	amount: number;
	updatedAt: string;
}

export interface WorkReportPage {
	generatedAt: string;
	page: number;
	hasMore: boolean;
	items: WorkReportHeader[];
}

export interface WorkReportHeader {
	id: string;
	date: string;
	updatedAt: string;
	partial: boolean;
	hours: number;
	entryCount: number;
	projectCount: number;
}

export interface WorkReportDetail {
	generatedAt: string;
	report: WorkReportHeader;
	from: string;
	to: string;
	standup: string | null;
	warnings: string[];
	projects: WorkProject[];
}

export interface WorkProject {
	name: string;
	client: string;
	hours: number;
	entries: WorkEntry[];
}

export interface WorkEntry {
	date: string;
	task: string;
	notes: string;
	hours: number;
	running: boolean;
	references: string[];
}

export interface TaxOverview {
	generatedAt: string;
	year: number;
	currency: 'CZK';
	latestStatus: 'queued' | 'processing' | 'completed' | 'failed' | null;
	processedAt: string | null;
	snapshot: TaxSnapshot | null;
}

export interface TaxSnapshot {
	asOfDate: string;
	openYear: boolean;
	estimatedRules: boolean;
	reserveTargetDate: string | null;
	reserve: number;
	liability: number;
	paid: number;
	remaining: number;
	overpayments: number;
	institutions: TaxInstitution[];
	receivedIncome: number;
	annualIncome: number;
	customForecast: boolean;
	expenses: number;
	businessBase: number;
	stockProceeds: number;
	stockBase: number;
	domesticDividends: number;
	foreignDividends: number;
	foreignWithheld: number;
	deductions: number;
	deductibleDonations: number;
	taxBase: number;
	healthBase: number;
	socialBase: number;
	payments: TaxPayment[];
	donations: TaxDonation[];
	warnings: string[];
}

export interface TaxInstitution {
	name: string;
	liability: number;
	paid: number;
	remaining: number;
	settlement: number;
	nextAdvance: number;
	periodicity: string;
	effectiveFrom: string;
}

export interface TaxPayment {
	date: string;
	role: string;
	amount: number;
	advance: boolean;
}

export interface TaxDonation {
	date: string | null;
	recipient: string;
	amount: number;
}
