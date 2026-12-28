<?php

declare(strict_types = 1);

namespace App\Dashboard\UI;

use App\Dashboard\DashboardHistory;
use App\Dashboard\DashboardValueGroup;
use App\Dashboard\DashboardValueTable;
use App\UI\Base\BaseAdminPresenterTemplate;
use Mistrfilda\Datetime\Types\ImmutableDateTime;

class DashboardTemplate extends BaseAdminPresenterTemplate
{

	public DashboardStockAllocation $stockAllocation;

	/** @var array<int, array<DashboardValueTable>> */
	public array $stockPerformanceTables = [];

	/** @var array<string, DashboardPriceDownloads> */
	public array $priceDownloads;

	public ImmutableDateTime|null $lastPortuDate;

	public DashboardHistory $history;

	/** @var array<string, DashboardValueGroup> */
	public array $dashboardValueGroups = [];

}
