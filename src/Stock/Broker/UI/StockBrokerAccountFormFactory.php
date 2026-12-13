<?php

declare(strict_types = 1);

namespace App\Stock\Broker\UI;

use App\Currency\CurrencyEnum;
use App\Stock\Broker\StockBrokerAccount;
use App\Stock\Broker\StockBrokerAccountFacade;
use App\Stock\Broker\StockBrokerAccountRepository;
use App\Stock\Broker\StockBrokerAccountTypeEnum;
use App\Stock\Broker\StockBrokerProviderEnum;
use App\UI\Control\Form\AdminForm;
use App\UI\Control\Form\AdminFormFactory;
use App\Utils\TypeValidator;
use Nette\Forms\Form;
use Nette\Utils\ArrayHash;
use Ramsey\Uuid\UuidInterface;

class StockBrokerAccountFormFactory
{

	public function __construct(
		private readonly AdminFormFactory $adminFormFactory,
		private readonly StockBrokerAccountFacade $facade,
		private readonly StockBrokerAccountRepository $repository,
	)
	{
	}

	public function create(UuidInterface|null $id, callable $onSuccess): AdminForm
	{
		$form = $this->adminFormFactory->create();

		$form->addSelect('provider', 'Broker', StockBrokerProviderEnum::getOptionsForAdminSelect())
			->setPrompt(AdminForm::SELECT_PLACEHOLDER)
			->setRequired('Vyberte brokera.');

		$form->addText('name', 'Název účtu (volitelné)')
			->setNullable()
			->addRule(Form::MaxLength, 'Název může mít nejvýše 120 znaků.', 120)
			->setHtmlAttribute('placeholder', 'Při prázdném poli se použije název brokera');

		$form->addSelect('accountType', 'Typ účtu', StockBrokerAccountTypeEnum::getOptionsForAdminSelect())
			->setDefaultValue(StockBrokerAccountTypeEnum::STANDARD->value)
			->setRequired('Vyberte typ účtu.');

		$form->addSelect('defaultCurrency', 'Výchozí měna účtu', CurrencyEnum::getOptionsForAdminSelect())
			->setPrompt(AdminForm::SELECT_PLACEHOLDER)
			->setRequired(false);

		$form->addTextArea('notes', 'Poznámky (poplatky, W-8BEN, dostupné trhy)', null, 4)
			->setNullable()
			->addRule(Form::MaxLength, 'Poznámka může mít nejvýše 2 000 znaků.', 2_000);

		$form->addCheckbox('isDefault', 'Výchozí účet při zakládání nové pozice')
			->setDefaultValue(false);

		$form->addCheckbox('isActive', 'Aktivní účet (propisovat do AI profilu a nabízet u pozic)')
			->setDefaultValue(true);

		$form->addSubmit('submit', 'Uložit');

		if ($id !== null) {
			$this->setDefaults($form, $this->repository->getById($id));
		}

		$form->onSuccess[] = function (AdminForm $form) use ($id, $onSuccess): void {
			$values = $form->getValues(ArrayHash::class);
			assert($values instanceof ArrayHash);

			$provider = StockBrokerProviderEnum::from(TypeValidator::validateString($values->provider));
			$name = TypeValidator::validateNullableString($values->name) ?? '';
			$accountType = StockBrokerAccountTypeEnum::from(TypeValidator::validateString($values->accountType));
			$defaultCurrency = $values->defaultCurrency !== null
				? CurrencyEnum::from(TypeValidator::validateString($values->defaultCurrency))
				: null;
			$notes = TypeValidator::validateNullableString($values->notes);
			$isDefault = TypeValidator::validateBool($values->isDefault);
			$isActive = TypeValidator::validateBool($values->isActive);

			if ($id === null) {
				$this->facade->create(
					$provider,
					$name,
					$accountType,
					$defaultCurrency,
					$notes,
					$isDefault,
					$isActive,
				);
			} else {
				$this->facade->update(
					$id,
					$provider,
					$name,
					$accountType,
					$defaultCurrency,
					$notes,
					$isDefault,
					$isActive,
				);
			}

			$onSuccess();
		};

		return $form;
	}

	private function setDefaults(AdminForm $form, StockBrokerAccount $account): void
	{
		$form->setDefaults([
			'provider' => $account->getProvider()->value,
			'name' => $account->getName(),
			'accountType' => $account->getAccountType()->value,
			'defaultCurrency' => $account->getDefaultCurrency()?->value,
			'notes' => $account->getNotes(),
			'isDefault' => $account->isDefault(),
			'isActive' => $account->isActive(),
		]);
	}

}
