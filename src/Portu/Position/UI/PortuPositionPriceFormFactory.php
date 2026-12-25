<?php

declare(strict_types = 1);

namespace App\Portu\Position\UI;

use App\Doctrine\NoEntityFoundException;
use App\Portu\Position\PortuPosition;
use App\Portu\Position\PortuPositionFacade;
use App\Portu\Position\PortuPositionRepository;
use App\Portu\Price\PortuAssetPriceRecord;
use App\Portu\Price\PortuAssetPriceRecordRepository;
use App\UI\Control\Form\AdminForm;
use App\UI\Control\Form\AdminFormFactory;
use App\Utils\TypeValidator;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Forms\Form;
use Nette\Utils\ArrayHash;
use Ramsey\Uuid\UuidInterface;

class PortuPositionPriceFormFactory
{

	public function __construct(
		private readonly AdminFormFactory $adminFormFactory,
		private readonly PortuPositionFacade $portuPositionFacade,
		private readonly PortuAssetPriceRecordRepository $portuAssetPriceRecordRepository,
		private readonly DatetimeFactory $datetimeFactory,
		private readonly PortuPositionRepository $portuPositionRepository,
	)
	{
	}

	public function create(
		UuidInterface $portuPositionId,
		int|null $previousPortuPositionPrice,
		callable $onSuccess,
	): AdminForm
	{
		$this->portuPositionRepository->getById($portuPositionId);
		$form = $this->createForm($portuPositionId, $onSuccess);
		if ($previousPortuPositionPrice !== null) {
			$this->setDefaults(
				$portuPositionId,
				$this->portuAssetPriceRecordRepository->getById($previousPortuPositionPrice),
				$form,
			);
		}

		return $form;
	}

	public function createQuick(
		PortuPosition $position,
		PortuAssetPriceRecord|null $latest,
		callable $onSuccess,
	): AdminForm
	{
		$form = $this->createForm($position->getId(), $onSuccess);
		if ($latest !== null) {
			$this->setDefaults($position->getId(), $latest, $form);
		} else {
			$form->setDefaults([
				'date' => $this->datetimeFactory->createToday(),
				'currentValuePrice' => $position->getCurrentTotalAmount()->getPrice(),
				'totalInvestedToThisDatePrice' => $position->getTotalInvestedAmount()->getPrice(),
			]);
		}

		$form->addCheckbox('overwrite', 'Přepsat existující záznam');
		$form->onValidate[] = function (AdminForm $form) use ($position): void {
			if ($form->hasErrors()) {
				return;
			}

			$values = $form->getValues();
			if (TypeValidator::validateBool($values->overwrite)) {
				return;
			}

			$date = TypeValidator::validateImmutableDatetime($values->date);
			if ($this->portuAssetPriceRecordRepository->findByPositionAndDate($date, $position) !== null) {
				$form->addError('Pro tento den už existuje záznam. Potvrďte jeho přepsání.');
			}
		};

		return $form;
	}

	private function createForm(UuidInterface $portuPositionId, callable $onSuccess): AdminForm
	{
		$form = $this->adminFormFactory->create();

		$form->addDatePicker('date', 'Datum')->setRequired();

		$form->addText(
			'currentValuePrice',
			'Aktuální hodnota',
		)->setRequired()->addRule(Form::Float);

		$form->addText(
			'totalInvestedToThisDatePrice',
			'Aktuálně zainvestovaná částka',
		)->setRequired()->addRule(Form::Float);

		$form
			->addCheckbox('shouldUpdateWholePosition', 'Aktualizovat cenu celého portfolia')
			->setDefaultValue(true);

		$form->onSuccess[] = function (Form $form) use ($portuPositionId, $onSuccess): void {
			$values = $form->getValues(ArrayHash::class);
			assert($values instanceof ArrayHash);

			$this->portuPositionFacade->updatePriceForDate(
				$portuPositionId,
				TypeValidator::validateImmutableDatetime($values->date),
				TypeValidator::validateFloat($values->currentValuePrice),
				TypeValidator::validateFloat($values->totalInvestedToThisDatePrice),
				TypeValidator::validateBool($values->shouldUpdateWholePosition),
			);

			$onSuccess();
		};

		$form->addSubmit('submit', 'Uložit');

		return $form;
	}

	private function setDefaults(
		UuidInterface $portuPositionId,
		PortuAssetPriceRecord $previousPriceRecord,
		AdminForm $form,
	): void
	{
		if (!$previousPriceRecord->getPortuPosition()->getId()->equals($portuPositionId)) {
			throw new NoEntityFoundException();
		}

		$defaults = [
			'date' => $this->datetimeFactory->createToday(),
			'currentValuePrice' => $previousPriceRecord->getCurrentValueAssetPrice()->getPrice(),
			'totalInvestedToThisDatePrice' => $previousPriceRecord->getTotalInvestedAmountAssetPrice()->getPrice(),
		];

		$form->setDefaults($defaults);
	}

}
