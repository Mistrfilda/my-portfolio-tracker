import type {
	ExpenseOverview,
	WorkIncomeOverview,
	WorkReportDetail,
	WorkReportPage,
	TaxOverview,
} from '../../src/shared/finance';

const generatedAt = '2026-06-15T12:00:00+02:00';
const common = { generatedAt, year: 2026, currency: 'CZK' } as const;

export function expenseFixture(): ExpenseOverview {
	const investmentAccount = 'Investiční (Demo)';
	const payment = {
		settled: '2026-06-10',
		transaction: '2026-06-09',
		account: 'Osobní (Demo)',
		type: 'Platba kartou',
		tagIds: [],
		mainTag: null,
	};
	return {
		...common,
		month: null,
		trend: {
			months: 6,
			current: [0, 0, 0, 0, 0, 32650, 0, 0, 0, 0, 0, 0],
			previous: [0, 0, 0, 0, 0, 25000, 0, 0, 0, 0, 0, 0],
			investments: [0, 0, 0, 0, 0, 20000, 0, 0, 0, 0, 0, 0],
			previousInvestments: Array<number>(12).fill(0),
			categories: [
				{ name: 'Bydlení', amount: 18500, change: 3500, relativeChange: 23.33 },
			],
		},
		total: -52650,
		investments: -20000,
		excludingInvestments: -32650,
		personalIncome: 98000,
		workIncome: 90500,
		dividendIncome: 1250,
		accounts: [
			{ name: payment.account, amount: -32650 },
			{ name: investmentAccount, amount: -20000 },
		],
		tags: [
			{ id: 1, name: 'Dovolená', count: 2, amount: -4650 },
			{ id: 2, name: 'Rodina', count: 1, amount: -3800 },
		],
		categories: [
			{
				name: 'Investice',
				amount: -20000,
				items: [
					{
						...payment,
						account: investmentAccount,
						amount: -20000,
						type: 'Odchozí platba',
						mainTag: 'Broker',
					},
				],
			},
			{
				name: 'Bydlení',
				amount: -18500,
				items: [
					{
						...payment,
						amount: -18500,
						type: 'Trvalý příkaz',
						mainTag: 'Nájem',
					},
				],
			},
			{
				name: 'Hypermarket',
				amount: -6200,
				items: [
					{ ...payment, amount: -5350 },
					{ ...payment, amount: -850, mainTag: 'Potraviny', tagIds: [1] },
				],
			},
			{
				name: 'Cestování',
				amount: -3800,
				items: [
					{ ...payment, amount: -3800, mainTag: 'Jízdenky', tagIds: [1, 2] },
				],
			},
			{
				name: 'Restaurace',
				amount: -2850,
				items: [{ ...payment, amount: -2850, mainTag: 'Obědy' }],
			},
			{
				name: 'Bez hlavního tagu',
				amount: -1300,
				items: [{ ...payment, amount: -1300 }],
			},
		],
	};
}

export function incomeFixture(): WorkIncomeOverview {
	const items = [90.5, 145, 128.75, 150, 132, 140].map((hours, i) => ({
		month: 6 - i,
		hours,
		hourlyRate: 1000,
		amount: hours * 1000,
		updatedAt: generatedAt,
	}));
	return {
		...common,
		currentMonth: 6,
		plan: {
			today: '2026-06-15',
			calendarDays: 16,
			workingDays: [15, 16, 17, 18, 19, 22, 23, 24, 25, 26].map(
				(day) => '2026-06-' + day,
			),
			goal: 110000,
			milestones: Array.from({ length: 12 }, (_, i) => 90000 + 5000 * i),
			hourOptions: [100, 125, 150, 175],
			hours: 90.5,
			hourlyRate: 1000,
			amount: 90500,
			updatedAt: generatedAt,
		},
		previous: [{ ...items[0]!, hours: 80, amount: 80000 }],
		goal: 110000,
		workingDaysLeft: 10,
		hours: 786.25,
		total: 786250,
		items,
	};
}

export function workFixture(): WorkReportDetail {
	return {
		generatedAt,
		report: {
			id: '00000000-0000-4000-8000-000000000123',
			date: '2026-06-15',
			updatedAt: generatedAt,
			partial: false,
			hours: 5.25,
			projectCount: 2,
			entryCount: 2,
		},
		from: '2026-06-12',
		to: '2026-06-12',
		standup:
			'V pátek jsem dokončil práci na vyhledávání.\n\n- Katalog: upravil jsem řazení produktů.\n- Obchod: prošel jsem připomínky k objednávkám.',
		warnings: [],
		projects: [
			{
				name: 'Katalog',
				client: 'Obchodní dům',
				hours: 4,
				entries: [
					{
						date: '2026-06-12',
						task: 'Vývoj',
						notes: 'Řazení výsledků podle ceny',
						hours: 4,
						running: false,
						references: ['Issue #42 · Vyhledávání · Uzavřeno'],
					},
				],
			},
			{
				name: 'Obchod',
				client: 'Tržiště',
				hours: 1.25,
				entries: [
					{
						date: '2026-06-12',
						task: 'Revize',
						notes: '',
						hours: 1.25,
						running: false,
						references: [],
					},
				],
			},
		],
	};
}

export function workPageFixture(): WorkReportPage {
	const { report } = workFixture();
	return {
		generatedAt,
		page: 1,
		hasMore: true,
		items: [
			report,
			{
				...report,
				id: '00000000-0000-4000-8000-000000000124',
				date: '2026-06-12',
				partial: true,
			},
		],
	};
}

export function taxFixture(): TaxOverview {
	const commonAdvance = {
		periodicity: 'měsíčně',
		effectiveFrom: 'Od podání přehledu',
	};
	return {
		...common,
		latestStatus: 'queued',
		processedAt: generatedAt,
		snapshot: {
			asOfDate: '2026-06-15',
			openYear: true,
			estimatedRules: false,
			reserveTargetDate: '2027-04-01',
			reserve: 32000,
			liability: 212000,
			paid: 95000,
			remaining: 90000,
			overpayments: 5000,
			institutions: [
				{
					name: 'Finanční úřad',
					liability: 95000,
					paid: 35000,
					remaining: 35000,
					settlement: 25000,
					nextAdvance: 38000,
					periodicity: '2× ročně',
					effectiveFrom: 'Po lhůtě pro podání DAP',
				},
				{
					...commonAdvance,
					name: 'Zdravotní pojišťovna',
					liability: 40000,
					paid: 25000,
					remaining: 20000,
					settlement: -5000,
					nextAdvance: 3500,
				},
				{
					...commonAdvance,
					name: 'ČSSZ',
					liability: 77000,
					paid: 35000,
					remaining: 35000,
					settlement: 7000,
					nextAdvance: 6700,
				},
			],
			receivedIncome: 640000,
			annualIncome: 1280000,
			customForecast: false,
			expenses: 768000,
			businessBase: 512000,
			stockProceeds: 218000,
			stockBase: 48000,
			domesticDividends: 2000,
			foreignDividends: 12000,
			foreignWithheld: 1800,
			deductions: 2000,
			deductibleDonations: 2000,
			taxBase: 570000,
			healthBase: 256000,
			socialBase: 281600,
			payments: [
				{
					date: '2026-01-05',
					role: 'ČSSZ – záloha',
					amount: 6500,
					advance: true,
				},
			],
			donations: [{ date: null, recipient: 'Nadace', amount: 2000 }],
			warnings: [],
		},
	};
}
