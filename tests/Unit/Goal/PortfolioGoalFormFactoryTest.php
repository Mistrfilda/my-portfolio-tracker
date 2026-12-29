<?php

declare(strict_types = 1);

namespace App\Test\Unit\Goal;

use App\FinancialIndependence\FinancialIndependenceCalculationInput;
use App\Goal\PortfolioGoalFacade;
use App\Goal\PortfolioGoalRepository;
use App\Goal\PortfolioGoalTypeEnum;
use App\Goal\UI\PortfolioGoalFormFactory;
use App\UI\Control\Form\AdminForm;
use App\UI\Control\Form\AdminFormFactory;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PortfolioGoalFormFactoryTest extends TestCase
{

	#[TestWith(['2027-01-01', '2027-12-31', 'yearly', 8, true])]
	#[TestWith(['2027-03-01', '2027-12-31', null, 8, false])]
	#[TestWith(['2027-01-01', '2027-12-31', 'quarterly', 8, false])]
	#[TestWith(['2027-01-01', '2027-12-31', 'yearly', 0, false])]
	#[TestWith(['2027-01-01', '2026-12-31', null, 8, false])]
	public function testAnnualReturnValidation(
		string $start,
		string $end,
		string|null $repeat,
		int $target,
		bool $valid,
	): void
	{
		$factory = $this->factory(self::createStub(PortfolioGoalFacade::class));
		$form = $factory->create(null, static fn () => null);
		$form->setValues([
			'type' => 'annual_performance',
			'startDate' => $start,
			'endDate' => $end,
			'repeatable' => $repeat,
			'goal' => $target,
		]);
		$form->validate();
		self::assertSame($valid, !$form->hasErrors());
	}

	public function testCreationFromCalculatorPreservesParametersAndLocksTheType(): void
	{
		$scenario = new FinancialIndependenceCalculationInput(1000, 100, 50, 6, 2, 0.3, 4, 1990, 80);
		$end = new ImmutableDateTime('2045-06-30');
		$goals = $this->createMock(PortfolioGoalFacade::class);
		$goals->expects(self::once())->method('create')->with(
			new ImmutableDateTime('2027-01-01'),
			$end,
			PortfolioGoalTypeEnum::PORTFOLIO_VALUE,
			30000.0,
			null,
			'My goal',
			(array) $scenario,
		);
		$form = $this->factory($goals)->create(null, static fn () => null, $scenario, 30000, $end);
		$form->setValues(['name' => 'My goal']);
		$form->validate();
		self::assertFalse($form->hasErrors());
		$form->onSuccess[0]($form, $form->getValues());
	}

	private function factory(PortfolioGoalFacade $goals): PortfolioGoalFormFactory
	{
		$forms = self::createStub(AdminFormFactory::class);
		$form = $this->getMockBuilder(AdminForm::class)->onlyMethods(['isSubmitted'])->getMock();
		$form->expects(self::atLeastOnce())->method('isSubmitted')->willReturn(false);
		$forms->method('create')->willReturn($form);
		$clock = self::createStub(DatetimeFactory::class);
		$clock->method('createToday')->willReturn(new ImmutableDateTime('2027-01-01'));
		return new PortfolioGoalFormFactory($forms, self::createStub(PortfolioGoalRepository::class), $goals, $clock);
	}

}
