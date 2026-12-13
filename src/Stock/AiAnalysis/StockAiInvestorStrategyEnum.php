<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis;

enum StockAiInvestorStrategyEnum: string
{

	case DIVIDEND_GROWTH = 'dividend_growth';
	case DIVIDEND_INCOME = 'dividend_income';
	case DIVIDEND_AND_TOTAL_RETURN = 'dividend_and_total_return';
	case TOTAL_RETURN = 'total_return';
	case VALUE = 'value';
	case BALANCED = 'balanced';

	public function getLabel(): string
	{
		return match ($this) {
			self::DIVIDEND_GROWTH => 'Dividendový růst',
			self::DIVIDEND_INCOME => 'Dividendový příjem',
			self::DIVIDEND_AND_TOTAL_RETURN => 'Dividendy + dlouhodobý celkový výnos',
			self::TOTAL_RETURN => 'Celkový výnos (růst / mix)',
			self::VALUE => 'Hodnotové investování (Value)',
			self::BALANCED => 'Vyvážená strategie',
		};
	}

	/**
	 * @return array<string, string>
	 */
	public static function getOptionsForAdminSelect(): array
	{
		$options = [];
		foreach (self::cases() as $case) {
			$options[$case->value] = $case->getLabel();
		}

		return $options;
	}

}
