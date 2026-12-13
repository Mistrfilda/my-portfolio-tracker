<?php

declare(strict_types = 1);

namespace App\Test\Unit\Stock\AiAnalysis;

use App\Admin\AppAdmin;
use App\Admin\CurrentAppAdminGetter;
use App\Currency\CurrencyEnum;
use App\Stock\AiAnalysis\StockAiAnalysisSettings;
use App\Stock\AiAnalysis\StockAiAnalysisSettingsFacade;
use App\Stock\AiAnalysis\StockAiAnalysisSettingsRepository;
use App\Stock\AiAnalysis\StockAiInvestorHorizonEnum;
use App\Stock\AiAnalysis\StockAiInvestorRiskToleranceEnum;
use App\Stock\AiAnalysis\StockAiInvestorStrategyEnum;
use App\Stock\AiAnalysis\StockAiInvestorTaxResidenceEnum;
use App\Stock\Broker\StockBrokerAccount;
use App\Stock\Broker\StockBrokerAccountRepository;
use App\Stock\Broker\StockBrokerAccountTypeEnum;
use App\Stock\Broker\StockBrokerProviderEnum;
use Doctrine\ORM\EntityManagerInterface;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use PHPUnit\Framework\TestCase;

class StockAiAnalysisSettingsFacadeTest extends TestCase
{

	public function testCreatesSettingsOnFirstSave(): void
	{
		$repository = $this->createStub(StockAiAnalysisSettingsRepository::class);
		$repository->method('findSettings')->willReturn(null);
		$entityManager = $this->createMock(EntityManagerInterface::class);
		$now = new ImmutableDateTime('2026-09-20 10:00:00');
		$datetimeFactory = $this->createStub(DatetimeFactory::class);
		$datetimeFactory->method('createNow')->willReturn($now);
		$entityManager->expects(self::once())->method('persist')->with(self::callback(
			static fn (StockAiAnalysisSettings $settings): bool => $settings->getInvestorInstructions() === 'Keep core holdings.'
				&& $settings->getUpdatedAt() === $now,
		));
		$entityManager->expects(self::once())->method('flush');
		$facade = new StockAiAnalysisSettingsFacade(
			$repository,
			$entityManager,
			$datetimeFactory,
			$this->createStub(CurrentAppAdminGetter::class),
		);

		self::assertSame(
			StockAiAnalysisSettingsFacade::DEFAULT_INVESTOR_INSTRUCTIONS,
			$facade->getInvestorInstructions(),
		);
		$facade->saveInvestorInstructions("  Keep core holdings.\n");
	}

	public function testUpdatesAndClearsExistingSettings(): void
	{
		$now = new ImmutableDateTime('2026-09-20 10:00:00');
		$settings = new StockAiAnalysisSettings(
			$this->createStub(AppAdmin::class),
			'Original preferences',
			$now->deductDaysFromDatetime(1),
		);
		$repository = $this->createStub(StockAiAnalysisSettingsRepository::class);
		$repository->method('findSettings')->willReturn($settings);
		$entityManager = $this->createMock(EntityManagerInterface::class);
		$entityManager->expects(self::never())->method('persist');
		$entityManager->expects(self::exactly(2))->method('flush');
		$datetimeFactory = $this->createStub(DatetimeFactory::class);
		$datetimeFactory->method('createNow')->willReturn($now);
		$facade = new StockAiAnalysisSettingsFacade(
			$repository,
			$entityManager,
			$datetimeFactory,
			$this->createStub(CurrentAppAdminGetter::class),
		);

		$facade->saveInvestorInstructions('Updated preferences');
		self::assertSame('Updated preferences', $facade->getInvestorInstructions());
		self::assertSame($now, $settings->getUpdatedAt());
		$facade->saveInvestorInstructions(" \n ");
		self::assertSame('', $settings->getInvestorInstructions());
		self::assertSame(
			StockAiAnalysisSettingsFacade::DEFAULT_INVESTOR_INSTRUCTIONS,
			$facade->getInvestorInstructions(),
		);
	}

	public function testSavesAndBuildsStructuredInvestorProfileWithActiveBrokers(): void
	{
		$now = new ImmutableDateTime('2026-12-13 10:00:00');
		$owner = $this->createStub(AppAdmin::class);
		$settings = new StockAiAnalysisSettings($owner, 'Keep core holdings.', $now->deductDaysFromDatetime(1));
		$repository = $this->createStub(StockAiAnalysisSettingsRepository::class);
		$repository->method('findSettings')->willReturn($settings);

		$activeAccount = new StockBrokerAccount(
			$owner,
			StockBrokerProviderEnum::OTHER,
			'Broker A',
			StockBrokerAccountTypeEnum::STANDARD,
			CurrencyEnum::USD,
			'Test account',
			true,
			true,
			$now,
		);
		$brokerRepository = $this->createStub(StockBrokerAccountRepository::class);
		$brokerRepository->method('findActiveForAppAdmin')->willReturn([$activeAccount]);

		$entityManager = $this->createMock(EntityManagerInterface::class);
		$entityManager->expects(self::once())->method('flush');
		$datetimeFactory = $this->createStub(DatetimeFactory::class);
		$datetimeFactory->method('createNow')->willReturn($now);

		$facade = new StockAiAnalysisSettingsFacade(
			$repository,
			$entityManager,
			$datetimeFactory,
			$this->createStub(CurrentAppAdminGetter::class),
			$brokerRepository,
		);

		$facade->saveProfile(
			'Prefer quality dividend payers.',
			StockAiInvestorTaxResidenceEnum::CZ,
			'  Review withholding rates  ',
			CurrencyEnum::CZK,
			StockAiInvestorStrategyEnum::DIVIDEND_GROWTH,
			StockAiInvestorHorizonEnum::YEARS_10_PLUS,
			StockAiInvestorRiskToleranceEnum::MEDIUM,
			15.0,
			30.0,
			25_000,
			true,
		);

		$profile = $facade->getInvestorProfile($owner);

		self::assertSame('CZ', $profile['taxResidence']);
		self::assertSame('CZK', $profile['baseCurrency']);
		self::assertSame('dividend_growth', $profile['strategy']);
		self::assertSame('10_plus_years', $profile['horizon']);
		self::assertSame('medium', $profile['riskTolerance']);
		self::assertSame(15.0, $profile['maxSinglePositionPercent']);
		self::assertSame(30.0, $profile['maxSectorPercent']);
		self::assertSame(25_000, $profile['monthlyContributionAmount']);
		self::assertSame('CZK', $profile['monthlyContributionCurrency']);
		self::assertArrayNotHasKey('allowFractionalShares', $profile);
		self::assertTrue($profile['considerCapitalGainsTaxTest']);
		self::assertSame(15, $profile['capitalGainsTaxTestWeightPercent']);
		self::assertSame('Review withholding rates', $profile['taxAndBrokerNotes']);
		self::assertCount(1, $profile['brokers']);
		self::assertSame('Broker A', $profile['brokers'][0]['name']);
	}

}
