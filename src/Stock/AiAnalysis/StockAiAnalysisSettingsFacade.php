<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis;

use App\Admin\AppAdmin;
use App\Admin\CurrentAppAdminGetter;
use App\Currency\CurrencyEnum;
use App\Stock\Broker\StockBrokerAccount;
use App\Stock\Broker\StockBrokerAccountRepository;
use Doctrine\ORM\EntityManagerInterface;
use Mistrfilda\Datetime\DatetimeFactory;

class StockAiAnalysisSettingsFacade
{

	public const string DEFAULT_INVESTOR_INSTRUCTIONS = 'Jsem dlouhodobý investor s preferencí kvalitních dividendových společností. '
		. 'Důležitá je udržitelnost dividend a dlouhodobý celkový výnos. Zajímavá společnost na plném nebo jednoduchém '
		. 'watchlistu nemusí vyplácet dividendu, pokud její kvalita, ocenění a investiční teze odůvodňují nákup. '
		. 'Absence dividendy sama o sobě není důvodem k jejímu odmítnutí.';

	public const int CAPITAL_GAINS_TAX_TEST_WEIGHT_PERCENT = 15;

	public function __construct(
		private readonly StockAiAnalysisSettingsRepository $repository,
		private readonly EntityManagerInterface $entityManager,
		private readonly DatetimeFactory $datetimeFactory,
		private readonly CurrentAppAdminGetter $currentAppAdminGetter,
		private readonly StockBrokerAccountRepository|null $brokerAccountRepository = null,
	)
	{
	}

	public function getSettings(AppAdmin|null $appAdmin = null): StockAiAnalysisSettings|null
	{
		return $this->repository->findSettings($appAdmin);
	}

	public function getInvestorInstructions(AppAdmin|null $appAdmin = null): string
	{
		$instructions = $this->repository->findSettings($appAdmin)?->getInvestorInstructions() ?? '';

		return trim($instructions) !== '' ? $instructions : self::DEFAULT_INVESTOR_INSTRUCTIONS;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getInvestorProfile(AppAdmin|null $appAdmin = null): array
	{
		$settings = $this->repository->findSettings($appAdmin);
		$taxResidence = $settings?->getTaxResidence() ?? StockAiInvestorTaxResidenceEnum::CZ;
		$baseCurrency = $settings?->getBaseCurrency() ?? CurrencyEnum::CZK;
		$strategy = $settings?->getStrategy() ?? StockAiInvestorStrategyEnum::DIVIDEND_AND_TOTAL_RETURN;
		$horizon = $settings?->getInvestmentHorizon() ?? StockAiInvestorHorizonEnum::YEARS_10_PLUS;
		$riskTolerance = $settings?->getRiskTolerance() ?? StockAiInvestorRiskToleranceEnum::MEDIUM;
		$maxSinglePositionPercent = $settings?->getMaxSinglePositionPercent();
		$maxSectorPercent = $settings?->getMaxSectorPercent();
		$monthlyContributionAmount = $settings?->getMonthlyContributionAmount();
		$considerCapitalGainsTaxTest = $settings?->shouldConsiderCapitalGainsTaxTest() ?? true;
		$taxNotes = $settings?->getTaxNotes();
		$brokers = $this->brokerAccountRepository !== null
			? array_map(
				static fn (StockBrokerAccount $account): array => $account->toProfileArray(),
				$this->brokerAccountRepository->findActiveForAppAdmin($appAdmin),
			)
			: [];

		return [
			'taxResidence' => $taxResidence->value,
			'baseCurrency' => $baseCurrency->value,
			'strategy' => $strategy->value,
			'horizon' => $horizon->value,
			'riskTolerance' => $riskTolerance->value,
			'maxSinglePositionPercent' => $maxSinglePositionPercent,
			'maxSectorPercent' => $maxSectorPercent,
			'monthlyContributionAmount' => $monthlyContributionAmount,
			'monthlyContributionCurrency' => $monthlyContributionAmount !== null ? $baseCurrency->value : null,
			'considerCapitalGainsTaxTest' => $considerCapitalGainsTaxTest,
			'capitalGainsTaxTestWeightPercent' => $considerCapitalGainsTaxTest
				? self::CAPITAL_GAINS_TAX_TEST_WEIGHT_PERCENT
				: 0,
			'taxAndBrokerNotes' => $taxNotes,
			'brokers' => $brokers,
		];
	}

	public function saveInvestorInstructions(string $instructions): void
	{
		$settings = $this->repository->findSettings();
		$now = $this->datetimeFactory->createNow();
		if ($settings === null) {
			$settings = new StockAiAnalysisSettings($this->currentAppAdminGetter->getAppAdmin(), $instructions, $now);
			$this->entityManager->persist($settings);
		} else {
			$settings->update($instructions, $now);
		}

		$this->entityManager->flush();
	}

	public function saveProfile(
		string $instructions,
		StockAiInvestorTaxResidenceEnum $taxResidence,
		string|null $taxNotes,
		CurrencyEnum $baseCurrency,
		StockAiInvestorStrategyEnum $strategy,
		StockAiInvestorHorizonEnum $investmentHorizon,
		StockAiInvestorRiskToleranceEnum $riskTolerance,
		float|null $maxSinglePositionPercent,
		float|null $maxSectorPercent,
		int|null $monthlyContributionAmount,
		bool $considerCapitalGainsTaxTest,
	): void
	{
		$settings = $this->repository->findSettings();
		$now = $this->datetimeFactory->createNow();
		if ($settings === null) {
			$settings = new StockAiAnalysisSettings(
				$this->currentAppAdminGetter->getAppAdmin(),
				$instructions,
				$now,
				$taxResidence,
				$taxNotes,
				$baseCurrency,
				$strategy,
				$investmentHorizon,
				$riskTolerance,
				$maxSinglePositionPercent,
				$maxSectorPercent,
				$monthlyContributionAmount,
				$considerCapitalGainsTaxTest,
			);
			$this->entityManager->persist($settings);
		} else {
			$settings->updateProfile(
				$instructions,
				$taxResidence,
				$taxNotes,
				$baseCurrency,
				$strategy,
				$investmentHorizon,
				$riskTolerance,
				$maxSinglePositionPercent,
				$maxSectorPercent,
				$monthlyContributionAmount,
				$considerCapitalGainsTaxTest,
				$now,
			);
		}

		$this->entityManager->flush();
	}

}
