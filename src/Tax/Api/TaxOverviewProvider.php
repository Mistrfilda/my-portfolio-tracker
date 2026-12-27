<?php

declare(strict_types = 1);

namespace App\Tax\Api;

use App\Tax\DTO\TaxDonationItemDTO;
use App\Tax\DTO\TaxInstitutionSummaryDTO;
use App\Tax\DTO\TaxPaymentItemDTO;
use App\Tax\DTO\TaxYearReportSnapshotDTO;
use App\Tax\TaxYearReportRepository;
use const DATE_ATOM;

final readonly class TaxOverviewProvider
{

	public function __construct(private TaxYearReportRepository $reports)
	{
	}

	/** @return array<string, mixed> */
	public function get(int $year): array
	{
		$latest = $this->reports->findLatestForYear($year);
		$completed = $this->reports->findLatestCompletedForYear($year);
		$snapshot = $completed?->getSnapshot();
		return [
			'year' => $year,
			'currency' => 'CZK',
			'latestStatus' => $latest?->getStatus()->value,
			'processedAt' => $completed?->getProcessingFinishedAt()?->format(DATE_ATOM),
			'snapshot' => $snapshot === null ? null : $this->snapshot($snapshot),
		];
	}

	/** @return array<string, mixed> */
	private function snapshot(TaxYearReportSnapshotDTO $data): array
	{
		return [
			'asOfDate' => $data->asOfDate,
			'openYear' => $data->isOpenYear,
			'estimatedRules' => $data->isEstimatedRules,
			'reserveTargetDate' => $data->reserveTargetDate,
			'reserve' => $data->totalReserveToPrepareCzk,
			'liability' => $data->totalAnnualLiabilityCzk,
			'paid' => $data->totalPaidAdvancesCzk,
			'remaining' => $data->totalExpectedRemainingAdvancesCzk,
			'overpayments' => $data->totalExpectedOverpaymentsCzk,
			'institutions' => array_map(static fn (TaxInstitutionSummaryDTO $institution): array => [
				'name' => $institution->institutionLabel,
				'liability' => $institution->annualLiabilityCzk,
				'paid' => $institution->paidAdvancesCzk,
				'remaining' => $institution->expectedRemainingAdvancesCzk,
				'settlement' => $institution->settlementCzk,
				'nextAdvance' => $institution->nextAdvanceAmountCzk,
				'periodicity' => $institution->nextAdvancePeriodicity,
				'effectiveFrom' => $institution->nextAdvanceEffectiveFrom,
			], $data->getInstitutionSummaries()),
			'receivedIncome' => $data->businessIncome->actualReceivedIncomeCzk,
			'annualIncome' => $data->businessIncome->usedAnnualIncomeCzk,
			'customForecast' => $data->businessIncome->useCustomForecast,
			'expenses' => $data->businessIncome->expensesCzk,
			'businessBase' => $data->businessIncome->taxBaseCzk,
			'stockProceeds' => $data->stockSales->totalProceedsCzk,
			'stockBase' => $data->stockSales->taxBaseSection10Czk,
			'domesticDividends' => $data->dividends->domesticGrossCzk,
			'foreignDividends' => $data->dividends->foreignGrossCzk,
			'foreignWithheld' => $data->dividends->foreignWithheldTaxCzk,
			'deductions' => $data->incomeTaxDetail->totalDeductionsCzk,
			'deductibleDonations' => $data->incomeTaxDetail->deductibleDonationsCzk,
			'taxBase' => $data->incomeTaxDetail->roundedTaxBaseCzk,
			'healthBase' => $data->healthInsuranceDetail->usedAssessmentBaseCzk,
			'socialBase' => $data->socialInsuranceDetail->usedAssessmentBaseCzk,
			'payments' => array_map(static fn (TaxPaymentItemDTO $payment): array => [
				'date' => $payment->date,
				'role' => $payment->roleLabel,
				'amount' => $payment->amountCzk,
				'advance' => $payment->countedAsAdvance,
			], $data->payments),
			'donations' => array_map(static fn (TaxDonationItemDTO $donation): array => [
				'date' => $donation->donatedAt,
				'recipient' => $donation->recipientName,
				'amount' => $donation->amountCzk,
			], $data->donations),
			'warnings' => $data->warnings,
		];
	}

}
