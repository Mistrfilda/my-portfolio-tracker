<?php

declare(strict_types = 1);

namespace App\Goal\UI\Control;

use App\UI\Base\BaseControlTemplate;
use Mistrfilda\Datetime\Types\ImmutableDateTime;

class PortfolioGoalControlTemplate extends BaseControlTemplate
{

	/** @var list<DashboardGoalGroup> */
	public array $groups;

	public int $total;

	public int $completed = 0;

	public bool $hasPerformance;

	public ImmutableDateTime $now;

}
