<?php

declare(strict_types = 1);

namespace App\Portu\Asset\UI;

use App\Portu\Position\PortuPosition;
use App\Portu\Price\PortuAssetPriceRecord;

final readonly class PortuPositionOverview
{

	/** @var array<string, array{value: float, invested: float}> */
	public array $history;

	/** @var list<PortuAssetPriceRecord> */
	public array $recent;

	public function __construct(public PortuPosition $position)
	{
		$records = $position->getPriceRecords();
		usort(
			$records,
			static fn (PortuAssetPriceRecord $a, PortuAssetPriceRecord $b): int => $a->getDate() <=> $b->getDate(),
		);

		$history = [];
		foreach ($records as $record) {
			$history[$record->getDate()->format('Y-m-d')] = [
				'value' => $record->getCurrentValue()->getPrice(),
				'invested' => $record->getTotalInvestedAmount()->getPrice(),
			];
		}

		$this->history = $history;
		$this->recent = array_reverse(array_slice($records, -5));
	}

}
