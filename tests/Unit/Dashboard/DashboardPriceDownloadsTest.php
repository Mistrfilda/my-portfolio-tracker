<?php

declare(strict_types = 1);

namespace App\Test\Unit\Dashboard;

use App\Crypto\Asset\CryptoAsset;
use App\Dashboard\UI\DashboardPriceDownloads;
use App\Stock\Asset\StockAsset;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use PHPUnit\Framework\TestCase;

class DashboardPriceDownloadsTest extends TestCase
{

	public function testOnlyKnownDownloadsContributeToTheTimeRange(): void
	{
		$first = new ImmutableDateTime('2026-12-24 22:25');
		$last = new ImmutableDateTime('2026-12-24 22:35');
		$stock = $this->createStub(StockAsset::class);
		$stock->method('getPriceDownloadedAt')->willReturn($last);
		$missing = $this->createStub(StockAsset::class);
		$missing->method('getPriceDownloadedAt')->willReturn(null);
		$crypto = $this->createStub(CryptoAsset::class);
		$crypto->method('getPriceDownloadedAt')->willReturn($first);

		$downloads = new DashboardPriceDownloads([$stock, $missing, $crypto]);
		self::assertSame($last, $downloads->latest);
		self::assertSame($first, $downloads->oldest);
		self::assertSame(1, $downloads->missing);
	}

	public function testEmptyPortfolioHasNoDownloadTime(): void
	{
		$downloads = new DashboardPriceDownloads([]);
		self::assertNull($downloads->latest);
		self::assertNull($downloads->oldest);
		self::assertSame(0, $downloads->missing);
	}

}
