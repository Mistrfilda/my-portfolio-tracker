<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis\UI;

use App\Currency\CurrencyEnum;
use App\Stock\AiAnalysis\StockAiAnalysisSettingsFacade;
use App\Stock\AiAnalysis\StockAiInvestorHorizonEnum;
use App\Stock\AiAnalysis\StockAiInvestorRiskToleranceEnum;
use App\Stock\AiAnalysis\StockAiInvestorStrategyEnum;
use App\Stock\AiAnalysis\StockAiInvestorTaxResidenceEnum;
use App\UI\Control\Form\AdminForm;
use App\UI\Control\Form\AdminFormFactory;
use App\Utils\TypeValidator;
use Nette\Application\UI\Form;
use Nette\Utils\ArrayHash;

class StockAiAnalysisSettingsFormFactory
{

	public function __construct(
		private readonly AdminFormFactory $adminFormFactory,
		private readonly StockAiAnalysisSettingsFacade $settingsFacade,
	)
	{
	}

	public function create(callable $onSuccess): AdminForm
	{
		$form = $this->adminFormFactory->create();
		$settings = $this->settingsFacade->getSettings();

		$form->addSelect(
			'taxResidence',
			'Daňová rezidence',
			StockAiInvestorTaxResidenceEnum::getOptionsForAdminSelect(),
		)
			->setRequired('Vyberte daňovou rezidenci.')
			->setDefaultValue(($settings?->getTaxResidence() ?? StockAiInvestorTaxResidenceEnum::CZ)->value);

		$form->addSelect(
			'baseCurrency',
			'Referenční měna portfolia',
			CurrencyEnum::getOptionsForAdminSelect(),
		)
			->setRequired('Vyberte referenční měnu.')
			->setDefaultValue(($settings?->getBaseCurrency() ?? CurrencyEnum::CZK)->value);

		$form->addSelect(
			'strategy',
			'Investiční strategie',
			StockAiInvestorStrategyEnum::getOptionsForAdminSelect(),
		)
			->setRequired('Vyberte investiční strategii.')
			->setDefaultValue(
				($settings?->getStrategy() ?? StockAiInvestorStrategyEnum::DIVIDEND_AND_TOTAL_RETURN)->value,
			);

		$form->addSelect(
			'investmentHorizon',
			'Investiční horizont',
			StockAiInvestorHorizonEnum::getOptionsForAdminSelect(),
		)
			->setRequired('Vyberte investiční horizont.')
			->setDefaultValue(($settings?->getInvestmentHorizon() ?? StockAiInvestorHorizonEnum::YEARS_10_PLUS)->value);

		$form->addSelect(
			'riskTolerance',
			'Tolerance rizika',
			StockAiInvestorRiskToleranceEnum::getOptionsForAdminSelect(),
		)
			->setRequired('Vyberte toleranci rizika.')
			->setDefaultValue(($settings?->getRiskTolerance() ?? StockAiInvestorRiskToleranceEnum::MEDIUM)->value);

		$form->addFloat('maxSinglePositionPercent', 'Max. podíl jedné pozice (%)')
			->setNullable()
			->setRequired(false)
			->addRule(Form::Range, 'Hodnota musí být mezi 1 a 100 %.', [1, 100])
			->setHtmlAttribute('placeholder', 'Prázdné = bez pevného stropu')
			->setDefaultValue($settings?->getMaxSinglePositionPercent());

		$form->addFloat('maxSectorPercent', 'Max. podíl jednoho sektoru (%)')
			->setNullable()
			->setRequired(false)
			->addRule(Form::Range, 'Hodnota musí být mezi 1 a 100 %.', [1, 100])
			->setHtmlAttribute('placeholder', 'Prázdné = bez pevného stropu')
			->setDefaultValue($settings?->getMaxSectorPercent());

		$form->addInteger('monthlyContributionAmount', 'Orientační měsíční vklad nového kapitálu')
			->setNullable()
			->setRequired(false)
			->addRule(Form::Min, 'Měsíční vklad musí být kladné číslo.', 1)
			->setHtmlAttribute('placeholder', 'např. 20000 (v referenční měně)')
			->setDefaultValue($settings?->getMonthlyContributionAmount());

		$form->addCheckbox(
			'considerCapitalGainsTaxTest',
			'Zohlednit daňový / časový test při návrhu prodeje (sekundární kritérium, váha ~15 %)',
		)
			->setDefaultValue($settings?->shouldConsiderCapitalGainsTaxTest() ?? true);

		$form->addTextArea('taxNotes', 'Daňové a brokerské poznámky (např. W-8BEN, poplatky)', null, 3)
			->setNullable()
			->addRule(Form::MaxLength, 'Poznámka může mít nejvýše 5 000 znaků.', 5_000)
			->setDefaultValue($settings?->getTaxNotes());

		$form->addTextArea('investorInstructions', 'Společný investiční prompt (doplňující pravidla)', null, 8)
			->addRule(Form::MaxLength, 'Prompt může mít nejvýše 20 000 znaků.', 20_000)
			->setDefaultValue($this->settingsFacade->getInvestorInstructions());

		$form->addSubmit('submit', 'Uložit profil investora a prompt');
		$form->onSuccess[] = function (Form $form) use ($onSuccess): void {
			$values = $form->getValues(ArrayHash::class);
			assert($values instanceof ArrayHash);

			$this->settingsFacade->saveProfile(
				TypeValidator::validateString($values->investorInstructions),
				StockAiInvestorTaxResidenceEnum::from(TypeValidator::validateString($values->taxResidence)),
				TypeValidator::validateNullableString($values->taxNotes),
				CurrencyEnum::from(TypeValidator::validateString($values->baseCurrency)),
				StockAiInvestorStrategyEnum::from(TypeValidator::validateString($values->strategy)),
				StockAiInvestorHorizonEnum::from(TypeValidator::validateString($values->investmentHorizon)),
				StockAiInvestorRiskToleranceEnum::from(TypeValidator::validateString($values->riskTolerance)),
				TypeValidator::validateNullableFloat($values->maxSinglePositionPercent),
				TypeValidator::validateNullableFloat($values->maxSectorPercent),
				TypeValidator::validateNullableInt($values->monthlyContributionAmount),
				TypeValidator::validateBool($values->considerCapitalGainsTaxTest),
			);
			$onSuccess();
		};

		return $form;
	}

}
