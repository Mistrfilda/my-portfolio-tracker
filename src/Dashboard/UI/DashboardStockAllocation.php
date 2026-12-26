<?php

declare(strict_types = 1);

namespace App\Dashboard\UI;

use App\Dashboard\DashboardValueGroup;

final readonly class DashboardStockAllocation
{

	public float|null $portfolioShare;

	/** @var array<string, array{amount: int, description: string|null}> */
	public array $currencies;

	public function __construct(DashboardValueGroup $totals, DashboardValueGroup $stocks)
	{
		[$value, $czk, $usd, $gbp, $eur] = $stocks->getPositions();
		$this->portfolioShare = $value->getPortfolioShare($totals->getPositions()[1]);

		$currencies = [];
		$remaining = $value->amount ?? 0.0;
		foreach (['USD' => $usd, 'CZK' => $czk, 'EUR' => $eur, 'GBP' => $gbp] as $currency => $position) {
			$remaining -= $position->amount ?? 0.0;
			$currencies[$currency] = [
				'amount' => (int) $position->amount,
				'description' => $position->getDescription(),
			];
		}

		if ($remaining >= 1) {
			$currencies['Ostatní'] = ['amount' => (int) $remaining, 'description' => null];
		}

		$this->currencies = $currencies;
	}

}
