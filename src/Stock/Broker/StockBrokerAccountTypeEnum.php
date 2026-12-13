<?php

declare(strict_types = 1);

namespace App\Stock\Broker;

enum StockBrokerAccountTypeEnum: string
{

	case STANDARD = 'standard';
	case DIP = 'dip';
	case PENSION = 'pension';
	case OTHER = 'other';

	public function getLabel(): string
	{
		return match ($this) {
			self::STANDARD => 'Běžný účet',
			self::DIP => 'DIP',
			self::PENSION => 'Penzijní účet',
			self::OTHER => 'Jiný',
		};
	}

	public function formatAccountName(string $name): string
	{
		return $this === self::STANDARD ? $name : sprintf('%s (%s)', $name, $this->getLabel());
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
