<?php

declare(strict_types = 1);

namespace App\Portu\Position\Api;

use App\Admin\AppAdmin;
use App\Asset\Api\PortfolioAmountsSerializer;
use App\Currency\CurrencyEnum;
use App\Portu\Position\PortuPosition;
use App\Portu\Position\PortuPositionRepository;

final readonly class PortuPortfolioProvider
{

	public function __construct(
		private PortuPositionRepository $positions,
		private PortfolioAmountsSerializer $amounts,
	)
	{
	}

	/** @return array<string, mixed> */
	public function portfolio(AppAdmin $owner): array
	{
		$positions = array_values(array_filter(
			$this->positions->findAllOpenedForAppAdmin($owner),
			static fn (PortuPosition $position): bool => $position->getPortuAsset()->getAppAdmin()->getId()->equals(
				$owner->getId(),
			),
		));

		$items = [];
		foreach ($positions as $position) {
			$currency = $position->getCurrency();
			$history = [];
			foreach ($position->getPriceRecords() as $record) {
				if ($record->getCurrency() !== $currency) {
					continue;
				}

				$date = $record->getDate()->format('Y-m-d');
				$history[$date] = [
					'date' => $date,
					'currentValue' => $record->getCurrentValue()->getPrice(),
					'investedAmount' => $record->getTotalInvestedAmount()->getPrice(),
				];
			}

			ksort($history);
			$items[] = [
				'id' => $position->getId()->toString(),
				'name' => $position->getPortuAsset()->getName(),
				'currency' => $currency->value,
				'startDate' => $position->getStartDate()->format('Y-m-d'),
				'startInvestment' => $position->getStartInvestment()->getPrice(),
				'monthlyIncrease' => $position->getMonthlyIncrease()->getPrice(),
				'amounts' => $this->amounts->positions([$position], $currency, brokerCost: false),
				'history' => array_values($history),
			];
		}

		return [
			'total' => $this->amounts->positions($positions, CurrencyEnum::CZK, brokerCost: true),
			'items' => $items,
		];
	}

}
