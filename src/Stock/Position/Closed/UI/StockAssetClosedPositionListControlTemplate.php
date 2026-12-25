<?php

declare(strict_types = 1);

namespace App\Stock\Position\Closed\UI;

use App\Asset\Price\SummaryPrice;
use App\Stock\Position\Closed\StockClosedPositionOverview;
use App\UI\Base\BaseControlTemplate;

class StockAssetClosedPositionListControlTemplate extends BaseControlTemplate
{

	public StockClosedPositionOverview $overview;

	/** @var array<string, SummaryPrice> */
	public array $marketDividends;

}
