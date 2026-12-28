<?php

declare(strict_types = 1);

namespace App\Goal\UI;

use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalOverview;
use App\UI\Base\BaseAdminPresenterTemplate;
use Mistrfilda\Datetime\Types\ImmutableDateTime;

class PortfolioGoalPresenterTemplate extends BaseAdminPresenterTemplate
{

	public PortfolioGoalOverview $overview;

	public PortfolioGoal|null $chartGoal;

	public string $goalCharts;

	public ImmutableDateTime $now;

}
