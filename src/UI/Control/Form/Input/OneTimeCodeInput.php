<?php

declare(strict_types = 1);

namespace App\UI\Control\Form\Input;

use App\Utils\TypeValidator;
use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;

final class OneTimeCodeInput extends TextInput
{

	public function __construct(public readonly bool $allowRecovery = false)
	{
		parent::__construct('Ověřovací kód');
		$this->setHtmlAttribute('autocomplete', 'one-time-code')
			->setHtmlAttribute('autocapitalize', 'off')
			->setHtmlAttribute('spellcheck', 'false')
			->setRequired('Zadejte kód.');

		if ($allowRecovery) {
			// Without JavaScript the same plain text field still accepts both formats.
			$this->setMaxLength(24);
		} else {
			$this->setHtmlAttribute('inputmode', 'numeric')
				->setMaxLength(6)
				->addRule(Form::Pattern, 'Zadejte šest číslic.', '[0-9]{6}');
		}
	}

	public function isRecoveryAttempt(): bool
	{
		return $this->allowRecovery && strlen(TypeValidator::validateString($this->rawValue)) > 6;
	}

	protected function getRenderedValue(): string|null
	{
		// Never send a submitted code back in the response, even if another field failed validation.
		return null;
	}

}
