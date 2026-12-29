<?php

declare(strict_types = 1);

namespace App\Goal\UI;

use App\FinancialIndependence\FinancialIndependenceCalculationInput;
use App\Goal\PortfolioGoalFacade;
use App\Goal\PortfolioGoalRepeatableEnum;
use App\Goal\PortfolioGoalRepository;
use App\Goal\PortfolioGoalTypeEnum;
use App\UI\Control\Form\AdminForm;
use App\UI\Control\Form\AdminFormFactory;
use App\Utils\TypeValidator;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Forms\Form;
use Ramsey\Uuid\UuidInterface;

class PortfolioGoalFormFactory
{

	public function __construct(
		private AdminFormFactory $adminFormFactory,
		private PortfolioGoalRepository $portfolioGoalRepository,
		private PortfolioGoalFacade $portfolioGoalFacade,
		private DatetimeFactory $clock,
	)
	{
	}

	/** @param callable(int): void $onSuccess */
	public function create(
		UuidInterface|null $id,
		callable $onSuccess,
		FinancialIndependenceCalculationInput|null $scenario = null,
		float|null $target = null,
		ImmutableDateTime|null $targetDate = null,
	): AdminForm
	{
		$form = $this->adminFormFactory->create();
		$existing = $id !== null ? $this->portfolioGoalRepository->getById($id) : null;
		$fixedType = $scenario !== null ? PortfolioGoalTypeEnum::PORTFOLIO_VALUE : $existing?->getType();
		$types = [];
		foreach (PortfolioGoalTypeEnum::cases() as $option) {
			$types[$option->value] = $option->format();
		}

		$form->addText('name', 'Vlastní název (nepovinný)')
			->setNullable()
			->addRule(Form::MaxLength, 'Název může mít nejvýše 100 znaků.', 100);
		$type = $form->addSelect('type', 'Typ', $types)->setRequired()->setPrompt(AdminForm::SELECT_PLACEHOLDER);
		$form->addDatePicker('startDate', 'Začátek')->setRequired();
		$form->addDatePicker('endDate', 'Konec')->setRequired();
		$form->addFloat('goal', $scenario !== null ? 'Cílová hodnota v Kč' : 'Cílová hodnota v Kč (u TWR v %)')
			->setHtmlAttribute('step', 'any')
			->setRequired();
		$form->addSelect('repeatable', 'Opakování', PortfolioGoalRepeatableEnum::getFormOptions())
			->setPrompt('Žádné');

		$form->addSubmit('submit', $existing !== null ? 'Uložit změny' : 'Vytvořit cíl');

		if ($existing !== null) {
			$form->setDefaults([
				'name' => $existing->getName(),
				'startDate' => $existing->getStartDate(),
				'endDate' => $existing->getEndDate(),
				'goal' => $existing->getGoal(),
				'repeatable' => $existing->getRepeatable()?->value,
			]);
		} elseif ($scenario !== null) {
			$form->setDefaults([
				'startDate' => $this->clock->createToday(),
				'endDate' => $targetDate,
				'goal' => round($target ?? 0, 2),
			]);
		}

		if ($fixedType !== null) {
			$type->setDisabled()->setDefaultValue($fixedType->value);
		}

		$form->onValidate[] = static function (AdminForm $form) use ($fixedType): void {
			if ($form->hasErrors()) {
				return;
			}

			$values = $form->getValues();
			$start = TypeValidator::validateImmutableDatetime($values->startDate);
			$end = TypeValidator::validateImmutableDatetime($values->endDate);
			$target = TypeValidator::validateFloat($values->goal);
			if (!is_finite($target) || $target <= 0) {
				$form['goal']->addError('Zadejte kladnou cílovou hodnotu.');
			}

			if ($start > $end) {
				$form['endDate']->addError('Konec nesmí být před začátkem cíle.');
			}

			$type = $fixedType ?? PortfolioGoalTypeEnum::from(TypeValidator::validateString($values->type));
			if (
				$type === PortfolioGoalTypeEnum::MONTHLY_INCOME
				&& in_array($values->repeatable, [
					PortfolioGoalRepeatableEnum::QUARTERLY->value,
					PortfolioGoalRepeatableEnum::YEARLY->value,
				], true)
			) {
				$form['repeatable']->addError('Pro delší období zvolte typ Příjem z práce.');
			}

			if ($type === PortfolioGoalTypeEnum::ANNUAL_PERFORMANCE) {
				if ($start->format('m-d') !== '01-01' || $end->format('Y-m-d') !== $start->format('Y') . '-12-31') {
					$form['endDate']->addError(
						'Pro roční TWR zvolte období od 1. ledna do 31. prosince stejného roku.',
					);
				}

				if (
					$values->repeatable !== null
					&& $values->repeatable !== PortfolioGoalRepeatableEnum::YEARLY->value
				) {
					$form['repeatable']->addError('Roční TWR lze opakovat pouze ročně.');
				}
			}
		};

		$form->onSuccess[] = function (AdminForm $form) use ($id, $onSuccess, $fixedType, $scenario): void {
			$values = $form->getValues();
			$name = TypeValidator::validateNullableString($values->name);
			$start = TypeValidator::validateImmutableDatetime($values->startDate);
			$end = TypeValidator::validateImmutableDatetime($values->endDate);
			$goal = TypeValidator::validateFloat($values->goal);
			$repeat = $values->repeatable !== null
				? PortfolioGoalRepeatableEnum::from(TypeValidator::validateString($values->repeatable))
				: null;
			if ($id !== null) {
				$this->portfolioGoalFacade->update($id, $start, $end, $goal, $repeat, $name);
			} else {
				$type = $fixedType ?? PortfolioGoalTypeEnum::from(TypeValidator::validateString($values->type));
				$this->portfolioGoalFacade->create(
					$start,
					$end,
					$type,
					$goal,
					$repeat,
					$name,
					$scenario !== null ? (array) $scenario : null,
				);
			}

			$onSuccess($end->getYear());
		};

		return $form;
	}

}
