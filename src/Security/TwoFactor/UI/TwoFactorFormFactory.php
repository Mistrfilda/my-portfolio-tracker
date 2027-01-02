<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor\UI;

use App\Admin\CurrentAppAdminGetter;
use App\Security\TwoFactor\TotpKeyException;
use App\Security\TwoFactor\TwoFactorAttemptsExceeded;
use App\Security\TwoFactor\TwoFactorAuthenticationFacade;
use App\Security\TwoFactor\TwoFactorSetupSession;
use App\UI\Control\Form\AdminForm;
use App\UI\Control\Form\AdminFormFactory;
use App\Utils\TypeValidator;
use Nette\Forms\Form;
use Nette\Utils\ArrayHash;
use SensitiveParameter;

final readonly class TwoFactorFormFactory
{

	public function __construct(
		private AdminFormFactory $forms,
		private CurrentAppAdminGetter $currentUser,
		private TwoFactorAuthenticationFacade $authentication,
		private TwoFactorSetupSession $setup,
	)
	{
	}

	public function createBegin(callable $onSuccess): AdminForm
	{
		$form = $this->forms->create();
		$this->addPassword($form);
		$form->addSubmit('submit', 'Zobrazit QR kód');
		$this->handle($form, function (#[SensitiveParameter] ArrayHash $values) use ($form, $onSuccess): void {
			if (!$this->authentication->beginSetup(
				$this->currentUser->getAppAdmin(),
				TypeValidator::validateString($values->password),
			)) {
				$form->addError('Heslo není správné nebo už je účet spárovaný.');
				return;
			}

			$onSuccess();
		});
		return $form;
	}

	/** @param callable(list<string>): void $onSuccess */
	public function createConfirm(callable $onSuccess): AdminForm
	{
		$form = $this->forms->create();
		$this->addCode($form);
		$form->addSubmit('submit', 'Potvrdit párování');
		$this->handle($form, function (#[SensitiveParameter] ArrayHash $values) use ($form, $onSuccess): void {
			$codes = $this->authentication->confirmSetup(
				$this->currentUser->getAppAdmin(),
				TypeValidator::validateString($values->code),
			);
			if ($codes === null) {
				$form->addError('Kód není platný. Zadejte nový kód z aplikace.');
				return;
			}

			$onSuccess($codes);
		});
		return $form;
	}

	public function createCancel(callable $onSuccess): AdminForm
	{
		$form = $this->forms->create();
		$form->addSubmit('submit', 'Zrušit párování');
		$form->onSuccess[] = function () use ($onSuccess): void {
			$this->setup->clear();
			$onSuccess();
		};
		return $form;
	}

	/** @param callable(list<string>): void $onSuccess */
	public function createRegenerate(callable $onSuccess): AdminForm
	{
		$form = $this->forms->create();
		$this->addPassword($form);
		$this->addCode($form);
		$form->addSubmit('submit', 'Nahradit záložní kódy');
		$this->handle($form, function (#[SensitiveParameter] ArrayHash $values) use ($form, $onSuccess): void {
			$codes = $this->authentication->regenerateCodes(
				$this->currentUser->getAppAdmin(),
				TypeValidator::validateString($values->password),
				TypeValidator::validateString($values->code),
			);
			if ($codes === null) {
				$form->addError('Zkontrolujte heslo a zadejte nový kód z aplikace.');
				return;
			}

			$onSuccess($codes);
		});
		return $form;
	}

	public function createDisable(callable $onSuccess): AdminForm
	{
		$form = $this->forms->create();
		$this->addPassword($form);
		$this->addCode($form, true);
		$form->addSubmit('submit', 'Vypnout TOTP');
		$this->handle($form, function (#[SensitiveParameter] ArrayHash $values) use ($form, $onSuccess): void {
			if (!$this->authentication->disable(
				$this->currentUser->getAppAdmin(),
				TypeValidator::validateString($values->password),
				TypeValidator::validateString($values->code),
			)) {
				$form->addError('Zkontrolujte heslo a zadejte nový kód z aplikace nebo platný záložní kód.');
				return;
			}

			$this->setup->clear();
			$onSuccess();
		});
		return $form;
	}

	private function addPassword(AdminForm $form): void
	{
		$form->addPassword('password', 'Současné heslo')
			->setHtmlAttribute('autocomplete', 'current-password')
			->setRequired('Zadejte současné heslo.');
	}

	private function addCode(AdminForm $form, bool $allowRecovery = false): void
	{
		$input = $form->addText('code', $allowRecovery ? 'Ověřovací nebo záložní kód' : 'Šestimístný kód')
			->setHtmlAttribute('autocomplete', 'one-time-code')
			->setRequired('Zadejte kód.');
		$form->onError[] = static function () use ($input): void {
			// A valid recovery code must not be echoed back after a password error.
			$input->setValue('');
		};
		if ($allowRecovery) {
			$input->setMaxLength(24);
		} else {
			$input->setHtmlAttribute('inputmode', 'numeric')
				->setMaxLength(6)
				->addRule(Form::Pattern, 'Zadejte šest číslic.', '[0-9]{6}');
		}
	}

	/** @param callable(ArrayHash): void $operation */
	private function handle(AdminForm $form, callable $operation): void
	{
		$form->onSuccess[] = static function (AdminForm $form) use ($operation): void {
			$values = $form->getValues(ArrayHash::class);
			assert($values instanceof ArrayHash);
			try {
				$operation($values);
			} catch (TwoFactorAttemptsExceeded) {
				$form->addError('Příliš mnoho pokusů. Počkejte několik minut a zkuste to znovu.');
			} catch (TotpKeyException) {
				$form->addError('Šifrovací klíč TOTP není dostupný nebo neodpovídá uloženému nastavení.');
			}
		};
	}

}
