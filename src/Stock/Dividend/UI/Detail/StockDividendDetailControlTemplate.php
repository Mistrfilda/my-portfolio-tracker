<?php

declare(strict_types = 1);

namespace App\Stock\Dividend\UI\Detail;

use App\Stock\Asset\StockAssetDetailDTO;
use App\Stock\Dividend\Safety\StockDividendSafetyScore;
use App\Stock\Dividend\UI\StockAssetDividendDetailDTO;
use App\UI\Base\BaseControlTemplate;

class StockDividendDetailControlTemplate extends BaseControlTemplate
{

	/** @var array<string, StockAssetDividendDetailDTO> */
	public array $periods;

	/** @var list<string> */
	public array $periodHeaders;

	/** @var array<int, float> */
	public array $annual;

	public float $maximum;

	public StockAssetDividendDetailDTO $total;

	public StockAssetDetailDTO $position;

	public float $currentPrice;

	public StockDividendSafetyScore $dividendSafetyScore;

}
