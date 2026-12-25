<?php

declare(strict_types = 1);

namespace App\Portu\Asset\UI;

use App\Asset\Price\PriceDiff;
use App\Portu\Position\PortuPosition;
use App\UI\Base\BaseAdminPresenterTemplate;

class PortuAssetPresenterTemplate extends BaseAdminPresenterTemplate
{

	/** @var array<PortuPosition> */
	public array $positions;

	public PortuPositionOverview|null $overview;

	public PriceDiff $profit;

	public string $historyJson;

	public string $today;

}
