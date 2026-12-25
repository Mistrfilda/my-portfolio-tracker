<?php

declare(strict_types = 1);

namespace App\Statistic\Total\UI\Control;

use App\Statistic\Total\PortfolioStatisticTotalGroup;
use App\UI\Base\BaseControlTemplate;

class PortfolioStatisticTotalControlTemplate extends BaseControlTemplate
{

	public bool $renderOnlyYears;

	/** @var array<PortfolioStatisticTotalGroup> */
	public array $groups;

	public string $matrix;

}
