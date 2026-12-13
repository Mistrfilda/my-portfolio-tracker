<?php

declare(strict_types = 1);

namespace App\Stock\Broker;

enum StockBrokerProviderEnum: string
{

	case PORTU = 'portu';
	case DEGIRO = 'degiro';
	case FIO = 'fio';
	case XTB = 'xtb';
	case IBKR = 'ibkr';
	case TRADING_212 = 'trading_212';
	case PATRIA = 'patria';
	case SAXO = 'saxo';
	case LYNX = 'lynx';
	case REVOLUT = 'revolut';
	case OTHER = 'other';

	public function getLabel(): string
	{
		return match ($this) {
			self::PORTU => 'Portu',
			self::DEGIRO => 'DEGIRO',
			self::FIO => 'Fio e-Broker',
			self::XTB => 'XTB',
			self::IBKR => 'Interactive Brokers',
			self::TRADING_212 => 'Trading 212',
			self::PATRIA => 'Patria Finance',
			self::SAXO => 'Saxo Bank',
			self::LYNX => 'LYNX',
			self::REVOLUT => 'Revolut',
			self::OTHER => 'Jiný',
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
