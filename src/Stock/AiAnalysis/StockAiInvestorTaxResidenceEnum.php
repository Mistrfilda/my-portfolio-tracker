<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis;

enum StockAiInvestorTaxResidenceEnum: string
{

	case CZ = 'CZ';
	case SK = 'SK';
	case DE = 'DE';
	case AT = 'AT';
	case OTHER = 'OTHER';

	public function getLabel(): string
	{
		return match ($this) {
			self::CZ => 'Česká republika (CZ)',
			self::SK => 'Slovensko (SK)',
			self::DE => 'Německo (DE)',
			self::AT => 'Rakousko (AT)',
			self::OTHER => 'Jiná',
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
