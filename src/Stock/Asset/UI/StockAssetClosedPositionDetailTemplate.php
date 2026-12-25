<?php

declare(strict_types = 1);

namespace App\Stock\Asset\UI;

use App\UI\Base\BaseAdminPresenterTemplate;

class StockAssetClosedPositionDetailTemplate extends BaseAdminPresenterTemplate
{

	public int|null $year;

	public bool $historical;

}
