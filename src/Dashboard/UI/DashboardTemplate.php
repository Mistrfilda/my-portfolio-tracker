<?php

declare(strict_types = 1);

namespace App\Dashboard\UI;

use App\Dashboard\DashboardHistory;
use App\Dashboard\DashboardValueGroup;
use App\UI\Base\BaseAdminPresenterTemplate;

class DashboardTemplate extends BaseAdminPresenterTemplate
{

	public DashboardStockAllocation $stockAllocation;

	public DashboardHistory $history;

	/** @var array<string, DashboardValueGroup> */
	public array $dashboardValueGroups = [];

}
