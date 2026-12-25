<?php

declare(strict_types = 1);

namespace App\Stock\Asset\Watchlist\UI;

use App\Stock\Asset\StockAsset;
use App\Stock\Asset\Watchlist\StockAssetWatchlist;
use App\UI\Base\BaseAdminPresenterTemplate;

class StockAssetWatchlistTemplate extends BaseAdminPresenterTemplate
{

	/** @var list<StockAssetWatchlist> */
	public array $targets;

	/** @var array<int, list<StockAsset>> */
	public array $matches = [];

}
