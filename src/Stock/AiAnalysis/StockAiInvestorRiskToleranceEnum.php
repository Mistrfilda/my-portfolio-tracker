<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis;

enum StockAiInvestorRiskToleranceEnum: string
{

	case LOW = 'low';
	case MEDIUM = 'medium';
	case HIGH = 'high';

	public function getLabel(): string
	{
		return match ($this) {
			self::LOW => 'Nízká (konzervativní)',
			self::MEDIUM => 'Střední (vyvážená)',
			self::HIGH => 'Vyšší (dynamická)',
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
