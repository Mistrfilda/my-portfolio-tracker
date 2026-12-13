<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis;

enum StockAiInvestorHorizonEnum: string
{

	case YEARS_3_5 = '3_5_years';
	case YEARS_5_10 = '5_10_years';
	case YEARS_10_PLUS = '10_plus_years';

	public function getLabel(): string
	{
		return match ($this) {
			self::YEARS_3_5 => '3–5 let',
			self::YEARS_5_10 => '5–10 let',
			self::YEARS_10_PLUS => '10+ let',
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
