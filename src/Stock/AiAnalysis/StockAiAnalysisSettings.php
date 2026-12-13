<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis;

use App\Admin\AppAdmin;
use App\Currency\CurrencyEnum;
use App\Doctrine\Entity;
use App\Doctrine\UpdatedAt;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Mistrfilda\Datetime\Types\ImmutableDateTime;

#[ORM\Entity]
#[ORM\Table(name: 'stock_ai_analysis_settings')]
class StockAiAnalysisSettings implements Entity
{

	use UpdatedAt;

	#[ORM\OneToOne(targetEntity: AppAdmin::class)]
	#[ORM\JoinColumn(nullable: false)]
	private AppAdmin $appAdmin;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: Types::INTEGER)]
	private int $id;

	#[ORM\Column(type: Types::TEXT)]
	private string $investorInstructions;

	#[ORM\Column(
		type: Types::STRING,
		enumType: StockAiInvestorTaxResidenceEnum::class,
		options: ['default' => StockAiInvestorTaxResidenceEnum::CZ->value],
	)]
	private StockAiInvestorTaxResidenceEnum $taxResidence = StockAiInvestorTaxResidenceEnum::CZ;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private string|null $taxNotes = null;

	#[ORM\Column(
		type: Types::STRING,
		enumType: CurrencyEnum::class,
		options: ['default' => CurrencyEnum::CZK->value],
	)]
	private CurrencyEnum $baseCurrency = CurrencyEnum::CZK;

	#[ORM\Column(
		type: Types::STRING,
		enumType: StockAiInvestorStrategyEnum::class,
		options: ['default' => StockAiInvestorStrategyEnum::DIVIDEND_AND_TOTAL_RETURN->value],
	)]
	private StockAiInvestorStrategyEnum $strategy = StockAiInvestorStrategyEnum::DIVIDEND_AND_TOTAL_RETURN;

	#[ORM\Column(
		type: Types::STRING,
		enumType: StockAiInvestorHorizonEnum::class,
		options: ['default' => StockAiInvestorHorizonEnum::YEARS_10_PLUS->value],
	)]
	private StockAiInvestorHorizonEnum $investmentHorizon = StockAiInvestorHorizonEnum::YEARS_10_PLUS;

	#[ORM\Column(
		type: Types::STRING,
		enumType: StockAiInvestorRiskToleranceEnum::class,
		options: ['default' => StockAiInvestorRiskToleranceEnum::MEDIUM->value],
	)]
	private StockAiInvestorRiskToleranceEnum $riskTolerance = StockAiInvestorRiskToleranceEnum::MEDIUM;

	#[ORM\Column(type: Types::FLOAT, nullable: true)]
	private float|null $maxSinglePositionPercent = null;

	#[ORM\Column(type: Types::FLOAT, nullable: true)]
	private float|null $maxSectorPercent = null;

	#[ORM\Column(type: Types::INTEGER, nullable: true)]
	private int|null $monthlyContributionAmount = null;

	#[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
	private bool $considerCapitalGainsTaxTest = true;

	public function __construct(
		AppAdmin $appAdmin,
		string $investorInstructions,
		ImmutableDateTime $now,
		StockAiInvestorTaxResidenceEnum $taxResidence = StockAiInvestorTaxResidenceEnum::CZ,
		string|null $taxNotes = null,
		CurrencyEnum $baseCurrency = CurrencyEnum::CZK,
		StockAiInvestorStrategyEnum $strategy = StockAiInvestorStrategyEnum::DIVIDEND_AND_TOTAL_RETURN,
		StockAiInvestorHorizonEnum $investmentHorizon = StockAiInvestorHorizonEnum::YEARS_10_PLUS,
		StockAiInvestorRiskToleranceEnum $riskTolerance = StockAiInvestorRiskToleranceEnum::MEDIUM,
		float|null $maxSinglePositionPercent = null,
		float|null $maxSectorPercent = null,
		int|null $monthlyContributionAmount = null,
		bool $considerCapitalGainsTaxTest = true,
	)
	{
		$this->appAdmin = $appAdmin;
		$this->updateProfile(
			$investorInstructions,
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

	public function update(string $investorInstructions, ImmutableDateTime $now): void
	{
		$this->investorInstructions = trim($investorInstructions);
		$this->updatedAt = $now;
	}

	public function updateProfile(
		string $investorInstructions,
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
		ImmutableDateTime $now,
	): void
	{
		$normalizedTaxNotes = $taxNotes !== null ? trim($taxNotes) : null;

		$this->investorInstructions = trim($investorInstructions);
		$this->taxResidence = $taxResidence;
		$this->taxNotes = $normalizedTaxNotes !== '' ? $normalizedTaxNotes : null;
		$this->baseCurrency = $baseCurrency;
		$this->strategy = $strategy;
		$this->investmentHorizon = $investmentHorizon;
		$this->riskTolerance = $riskTolerance;
		$this->maxSinglePositionPercent = $maxSinglePositionPercent;
		$this->maxSectorPercent = $maxSectorPercent;
		$this->monthlyContributionAmount = $monthlyContributionAmount;
		$this->considerCapitalGainsTaxTest = $considerCapitalGainsTaxTest;
		$this->updatedAt = $now;
	}

	public function getAppAdmin(): AppAdmin
	{
		return $this->appAdmin;
	}

	public function getId(): int
	{
		return $this->id;
	}

	public function getInvestorInstructions(): string
	{
		return $this->investorInstructions;
	}

	public function getTaxResidence(): StockAiInvestorTaxResidenceEnum
	{
		return $this->taxResidence;
	}

	public function getTaxNotes(): string|null
	{
		return $this->taxNotes;
	}

	public function getBaseCurrency(): CurrencyEnum
	{
		return $this->baseCurrency;
	}

	public function getStrategy(): StockAiInvestorStrategyEnum
	{
		return $this->strategy;
	}

	public function getInvestmentHorizon(): StockAiInvestorHorizonEnum
	{
		return $this->investmentHorizon;
	}

	public function getRiskTolerance(): StockAiInvestorRiskToleranceEnum
	{
		return $this->riskTolerance;
	}

	public function getMaxSinglePositionPercent(): float|null
	{
		return $this->maxSinglePositionPercent;
	}

	public function getMaxSectorPercent(): float|null
	{
		return $this->maxSectorPercent;
	}

	public function getMonthlyContributionAmount(): int|null
	{
		return $this->monthlyContributionAmount;
	}

	public function shouldConsiderCapitalGainsTaxTest(): bool
	{
		return $this->considerCapitalGainsTaxTest;
	}

}
