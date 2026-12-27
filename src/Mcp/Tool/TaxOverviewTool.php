<?php

declare(strict_types = 1);

namespace App\Mcp\Tool;

use App\Admin\CurrentAppAdminGetter;
use App\Currency\CurrencyEnum;
use App\Mcp\Support\McpInvalidInputException;
use App\Tax\Calculator\TaxYearCalculationOrchestrator;
use App\Tax\DTO\TaxYearReportSnapshotDTO;
use App\Tax\Rules\TaxYearRulesProvider;
use App\Tax\TaxYearDonation;
use App\Tax\TaxYearDonationRepository;
use App\Tax\TaxYearProfile;
use App\Tax\TaxYearProfileRepository;
use App\Tax\TaxYearReportRepository;
use Mistrfilda\Datetime\DatetimeFactory;
use const DATE_ATOM;

class TaxOverviewTool
{

	private const int PAGE_SIZE = 20;

	public function __construct(
		private readonly CurrentAppAdminGetter $currentAppAdminGetter,
		private readonly DatetimeFactory $datetimeFactory,
		private readonly TaxYearProfileRepository $profileRepository,
		private readonly TaxYearDonationRepository $donationRepository,
		private readonly TaxYearReportRepository $reportRepository,
		private readonly TaxYearRulesProvider $rulesProvider,
		private readonly TaxYearCalculationOrchestrator $calculationOrchestrator,
	)
	{
	}

	/**
	 * @return array<string, mixed>
	 */
	public function execute(
		int|null $year = null,
		int|null $scenarioIncomeCzk = null,
		string $section = 'summary',
		int $offset = 0,
	): array
	{
		$now = $this->datetimeFactory->createNow();
		$year ??= $now->getYear();
		if ($year < 2020 || $year > 2100) {
			throw new McpInvalidInputException('year must be between 2020 and 2100.');
		}

		$isOverview = $section === 'summary' || $section === 'all';
		if ($offset < 0 || ($isOverview && $offset !== 0)) {
			throw new McpInvalidInputException('Use a non-negative offset only for itemized sections.');
		}

		if ($scenarioIncomeCzk !== null && (!$isOverview || $scenarioIncomeCzk < 0)) {
			throw new McpInvalidInputException('Use a non-negative scenarioIncomeCzk with section "summary" or "all".');
		}

		$owner = $this->currentAppAdminGetter->getAppAdmin();
		$latest = $this->reportRepository->findLatestForYear($year, $owner);
		$completed = $this->reportRepository->findLatestCompletedForYear($year, $owner);
		$snapshot = $completed?->getSnapshot();
		$context = [
			'generatedAt' => $now->format(DATE_ATOM),
			'year' => $year,
			'currency' => CurrencyEnum::CZK->value,
			'section' => $section,
			'hasSnapshot' => $snapshot !== null,
			'latestReport' => $latest === null ? null : [
				'status' => $latest->getStatus()->value,
				'statusLabel' => $latest->getStatusLabel(),
				'createdAt' => $latest->getCreatedAt()->format(DATE_ATOM),
				'isPending' => $latest->isPending($now),
				'canRetry' => $latest->canRetry($now),
			],
			'completedReport' => $completed === null ? null : [
				'asOfDate' => $snapshot?->asOfDate,
				'processedAt' => $completed->getProcessingFinishedAt()?->format(DATE_ATOM),
			],
		];

		$sections = [
			'stockSales' => $snapshot->stockSales->items ?? [],
			'dividends' => $snapshot->dividends->items ?? [],
			'payments' => $snapshot->payments ?? [],
			'donations' => $snapshot->donations ?? [],
		];
		if (!$isOverview) {
			$items = $sections[$section] ?? throw new McpInvalidInputException(
				'section must be summary, all, stockSales, dividends, payments or donations.',
			);
			$total = count($items);

			return [
				...$context,
				'totalCount' => $total,
				'offset' => $offset,
				'nextOffset' => $offset + self::PAGE_SIZE < $total ? $offset + self::PAGE_SIZE : null,
				'items' => array_slice($items, $offset, self::PAGE_SIZE),
			];
		}

		$scenario = null;
		if ($scenarioIncomeCzk !== null) {
			if ($snapshot === null || !$snapshot->isOpenYear) {
				throw new McpInvalidInputException('A scenario requires a completed report for an open tax year.');
			}

			$scenario = $this->calculationOrchestrator->recalculateScenario($snapshot, $scenarioIncomeCzk);
		}

		$profile = $this->profileRepository->findByYear($year, $owner);
		$manualDonations = $profile === null ? [] : $this->donationRepository->findByProfile($profile, $owner);
		$availableYears = array_unique([...$this->rulesProvider->getSupportedYears(), $now->getYear(), $year]);
		sort($availableYears);
		$bankDonationsCount = 0;
		$bankDonationsTotalCzk = 0;
		foreach ($sections['donations'] as $donation) {
			if ($donation->source === 'bank_expense') {
				$bankDonationsCount++;
				$bankDonationsTotalCzk += $donation->amountCzk;
			}
		}

		return [
			...$context,
			'availableYears' => $availableYears,
			'profile' => [
				'isSaved' => $profile !== null,
				'updatedAt' => $profile?->getUpdatedAt()->format(DATE_ATOM),
				...$this->serializeProfile($profile ?? new TaxYearProfile($owner, $year, $now)),
			],
			'manualDonations' => array_map(static fn (TaxYearDonation $donation): array => [
				'id' => $donation->getId()->toString(),
				'recipientName' => $donation->getRecipientName(),
				'amountCzk' => $donation->getAmountCzk(),
				'donatedAt' => $donation->getDonatedAt()?->format('Y-m-d'),
				'note' => $donation->getNote(),
			], $manualDonations),
			'bankDonationsCount' => $bankDonationsCount,
			'bankDonationsTotalCzk' => $bankDonationsTotalCzk,
			'yearRules' => $this->serializeRules($year),
			'itemCounts' => array_map(count(...), $sections),
			'snapshot' => $section === 'summary' && $snapshot !== null ? $this->summarize($snapshot) : $snapshot,
			'scenarioComparison' => $scenario,
		];
	}

	/**
	 * @return array<mixed>
	 */
	private function summarize(TaxYearReportSnapshotDTO $snapshot): array
	{
		$summary = get_object_vars($snapshot);
		$summary['stockSales'] = get_object_vars($snapshot->stockSales);
		$summary['dividends'] = get_object_vars($snapshot->dividends);
		unset($summary['stockSales']['items'], $summary['dividends']['items'], $summary['payments'], $summary['donations']);

		return $summary;
	}

	/**
	 * @return array<string, bool|int|float>
	 */
	private function serializeRules(int $year): array
	{
		$rules = $this->rulesProvider->getForYear($year);

		return [
			'isEstimated' => $rules->isEstimated,
			'basicTaxPercent' => round($rules->basicTaxRate * 100, 2),
			'higherTaxPercent' => round($rules->higherTaxRate * 100, 2),
			'healthAssessmentBasePercent' => round($rules->healthAssessmentBaseRate * 100, 2),
			'healthInsurancePercent' => round($rules->healthInsuranceRate * 100, 2),
			'socialAssessmentBasePercent' => round($rules->socialAssessmentBaseRate * 100, 2),
			'socialInsurancePercent' => round($rules->socialInsuranceRate * 100, 2),
			'donationMinCzk' => $rules->giftMinCzk,
			'donationMinBasePercent' => round($rules->giftMinBasePercentage * 100, 2),
			'donationMaxBasePercent' => round($rules->giftMaxBasePercentage * 100, 2),
		];
	}

	/**
	 * @return array<string, bool|int|string|null>
	 */
	private function serializeProfile(TaxYearProfile $profile): array
	{
		return [
			'expenseFlatRate' => $profile->getExpenseFlatRate()->value,
			'activeMonthsHealth' => $profile->getActiveMonthsHealth(),
			'activeMonthsSocial' => $profile->getActiveMonthsSocial(),
			'dividendMode' => $profile->getDividendMode()->value,
			'includePreviousDecemberWorkIncome' => $profile->isIncludePreviousDecemberWorkIncome(),
			'manualBusinessIncomeAdjustmentCzk' => $profile->getManualBusinessIncomeAdjustmentCzk(),
			'manualBusinessIncomeAdjustmentNote' => $profile->getManualBusinessIncomeAdjustmentNote(),
			'useCustomForecast' => $profile->isUseCustomForecast(),
			'customForecastAnnualIncomeCzk' => $profile->getCustomForecastAnnualIncomeCzk(),
			'reserveTargetDate' => $profile->getReserveTargetDate(),
			'expectedMonthlyHealthAdvanceCzk' => $profile->getExpectedMonthlyHealthAdvanceCzk(),
			'expectedMonthlySocialAdvanceCzk' => $profile->getExpectedMonthlySocialAdvanceCzk(),
			'expectedRemainingIncomeTaxAdvancesCzk' => $profile->getExpectedRemainingIncomeTaxAdvancesCzk(),
			'confirmedIncomeTaxAdvancesCzk' => $profile->getConfirmedIncomeTaxAdvancesCzk(),
			'confirmedHealthAdvancesCzk' => $profile->getConfirmedHealthAdvancesCzk(),
			'confirmedSocialAdvancesCzk' => $profile->getConfirmedSocialAdvancesCzk(),
			'pensionAndLifeDeductionCzk' => $profile->getPensionAndLifeDeductionCzk(),
			'mortgageInterestDeductionCzk' => $profile->getMortgageInterestDeductionCzk(),
			'otherDeductionsCzk' => $profile->getOtherDeductionsCzk(),
			'otherTaxCreditsCzk' => $profile->getOtherTaxCreditsCzk(),
			'isClosed' => $profile->isClosed(),
		];
	}

}
