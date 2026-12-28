<?php

declare(strict_types = 1);

namespace App\System;

use Mistrfilda\Datetime\Types\ImmutableDateTime;

final readonly class SystemOverview
{

	public function __construct(
		public int $priceTotal,
		public int $priceCount,
		public int $dividendTotal,
		public int|null $dividendCount,
		public int $valuationTotal,
		public int|null $valuationCount,
		public int|null $analystTargetCount,
		public ImmutableDateTime|null $twelveDataUpdatedAt,
		public ImmutableDateTime|null $pseUpdatedAt,
		public ImmutableDateTime|null $puppeteerUpdatedAt,
		public ImmutableDateTime|null $dividendsUpdatedAt,
		public ImmutableDateTime|null $valuationsUpdatedAt,
		public int|null $cnbCurrencyCount,
		public int|null $ecbCurrencyCount,
		public int|null $cryptoPriceCount,
		public int|null $industryCount,
		public ImmutableDateTime|null $monitoringEnabledAt,
		public ImmutableDateTime|null $expenseTagsProcessedAt,
		public string $phpDeployVersion,
		public string $nginxDeployVersion,
	)
	{
	}

}
