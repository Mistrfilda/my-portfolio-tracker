<?php

declare(strict_types = 1);

namespace App\Dashboard\UI;

use App\Crypto\Asset\CryptoAsset;
use App\Stock\Asset\StockAsset;
use Mistrfilda\Datetime\Types\ImmutableDateTime;

final readonly class DashboardPriceDownloads
{

	public ImmutableDateTime|null $latest;

	public ImmutableDateTime|null $oldest;

	public int $missing;

	/** @param array<StockAsset|CryptoAsset> $assets */
	public function __construct(array $assets)
	{
		$dates = [];
		foreach ($assets as $asset) {
			$date = $asset->getPriceDownloadedAt();
			if ($date !== null) {
				$dates[] = $date;
			}
		}

		$this->latest = $dates === [] ? null : max($dates);
		$this->oldest = $dates === [] ? null : min($dates);
		$this->missing = count($assets) - count($dates);
	}

}
