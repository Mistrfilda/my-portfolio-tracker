<?php

declare(strict_types = 1);

namespace App\Portu\Asset\UI;

use App\UI\Control\Chart\ChartData;
use App\UI\Control\Chart\ChartDataProvider;
use App\UI\Control\Chart\ChartDataSet;
use Mistrfilda\Datetime\Types\ImmutableDateTime;

final readonly class PortuPositionChartDataProvider implements ChartDataProvider
{

	public function __construct(private PortuPositionOverview $overview)
	{
	}

	public function getChartData(): ChartDataSet
	{
		$value = new ChartData('Hodnota pozice', false);
		$invested = new ChartData('Celkem vloženo', false, true);
		foreach ($this->overview->history as $date => $record) {
			$label = (new ImmutableDateTime($date))->format('j. n. Y');
			$value->add($label, $record['value']);
			$invested->add($label, $record['invested']);
		}

		return new ChartDataSet([$value, $invested], ' ' . $this->overview->position->getCurrency()->value);
	}

	/** @param array<string, string> $parameters */
	public function processParametersFromRequest(array $parameters): void
	{
		// The presenter selects the position for the signed-in user.
	}

	public function getIdForChart(): string
	{
		return 'portu-position-history';
	}

}
