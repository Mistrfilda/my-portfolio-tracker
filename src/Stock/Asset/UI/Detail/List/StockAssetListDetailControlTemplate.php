<?php

declare(strict_types = 1);

namespace App\Stock\Asset\UI\Detail\List;

use App\UI\Base\BaseControlTemplate;

class StockAssetListDetailControlTemplate extends BaseControlTemplate
{

	/** @var list<StockPositionSummary> */
	public array $summaries;

	public float $totalInvestedAmountInCzk;

	public StockAssetListDetailControlEnum $assetDetailControlEnum;

}
