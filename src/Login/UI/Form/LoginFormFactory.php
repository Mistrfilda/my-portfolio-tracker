<?php

declare(strict_types = 1);

namespace App\Login\UI\Form;

use App\Admin\CurrentAppAdminGetter;
use App\Security\TwoFactor\TotpKeyException;
use App\Security\TwoFactor\TwoFactorAttemptsExceeded;
use App\Security\TwoFactor\TwoFactorLogin;
use App\Security\TwoFactor\TwoFactorRequired;
use App\UI\Control\Form\AdminForm;
use App\UI\Control\Form\AdminFormFactory;
use App\Utils\TypeValidator;
use Nette\Security\AuthenticationException;
use Nette\Utils\ArrayHash;

class LoginFormFactory
{

	public function __construct(
		private AdminFormFactory $adminFormFactory,
		private CurrentAppAdminGetter $currentAppAdminGetter,
		private TwoFactorLogin $twoFactorLogin,
	)
	{
	}

	public function create(callable $onSuccess, callable $onChallenge): AdminForm
	{
		$form = $this->adminFormFactory->create();

		$form->addText('username', 'Username')
			->setHtmlAttribute('autocomplete', 'username')
			->setRequired();

		$form->addPassword('password', 'Password')
			->setHtmlAttribute('autocomplete', 'current-password')
			->setRequired();

		$form->addSubmit('submit', 'Submit');

		$form->onSuccess[] = function (AdminForm $form) use ($onSuccess, $onChallenge): void {
			$values = $form->getValues(LoginFormDTO::class);
			assert($values instanceof LoginFormDTO);

			try {
				$this->currentAppAdminGetter->login($values->username, $values->password);
			} catch (TwoFactorRequired) {
				$onChallenge();
				return;
			} catch (AuthenticationException) {
				$form->addError('Nesprávná kombinace uživatelského jména a hesla');

				return;
			}

			$onSuccess();
		};

		return $form;
	}

	public function createVerification(callable $onSuccess): AdminForm
	{
		$form = $this->adminFormFactory->create();
		$form->addOneTimeCode('code', allowRecovery: true)->setHtmlAttribute('autofocus');
		$form->addCheckbox('remember');
		$form->addSubmit('submit', 'Ověřit a přihlásit se');
		$form->onSuccess[] = function (AdminForm $form) use ($onSuccess): void {
			$values = $form->getValues(ArrayHash::class);
			assert($values instanceof ArrayHash);
			try {
				$identity = $this->twoFactorLogin->confirm(
					TypeValidator::validateString($values->code),
					TypeValidator::validateBool($values->remember),
				);
			} catch (TwoFactorAttemptsExceeded) {
				$form->addError('Příliš mnoho pokusů. Počkejte několik minut a zkuste se přihlásit znovu.');
				return;
			} catch (TotpKeyException) {
				$form->addError('Kód z aplikace nelze ověřit. Použijte záložní kód nebo kontaktujte správce.');
				return;
			}

			if ($identity === null) {
				$form->addError('Kód není platný nebo už byl použit. Zadejte nový kód.');
				return;
			}

			$this->currentAppAdminGetter->login($identity);
			$onSuccess();
		};
		return $form;
	}

	public function createCancel(callable $onSuccess): AdminForm
	{
		$form = $this->adminFormFactory->create();
		$form->addSubmit('submit', 'Zpět k přihlášení');
		$form->onSuccess[] = function () use ($onSuccess): void {
			$this->twoFactorLogin->cancel();
			$onSuccess();
		};
		return $form;
	}

}
