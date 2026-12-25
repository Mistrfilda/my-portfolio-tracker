<?php

declare(strict_types = 1);

namespace App\Test\Unit\Stock\Asset\UI\Detail\List;

use App\Stock\Asset\UI\Detail\List\DividendYieldHeatmap;
use PHPUnit\Framework\TestCase;

class DividendYieldHeatmapTest extends TestCase
{

	public function testUsesOneRelativeScaleAcrossBothColumns(): void
	{
		$heatmap = new DividendYieldHeatmap([
			'a' => ['current' => 1.0, 'onCost' => 6.0],
			'b' => ['current' => 2.0, 'onCost' => 7.0],
			'c' => ['current' => 3.0, 'onCost' => 8.0],
			'd' => ['current' => 4.0, 'onCost' => 9.0],
			'e' => ['current' => 5.0, 'onCost' => 100.0],
		]);

		self::assertSame(0, $heatmap->getLevel(1.0));
		self::assertSame(1, $heatmap->getLevel(3.0));
		self::assertSame(2, $heatmap->getLevel(5.0));
		self::assertSame(2, $heatmap->getLevel(6.0));
		self::assertSame(3, $heatmap->getLevel(9.0));
		self::assertSame(4, $heatmap->getLevel(100.0));
	}

	public function testTiesUseTheDisplayedPrecisionAndZeroDoesNotAffectTheScale(): void
	{
		$heatmap = new DividendYieldHeatmap([
			'a' => ['current' => 2.0, 'onCost' => 4.131],
			'b' => ['current' => 4.134, 'onCost' => 4.132],
			'c' => ['current' => 0.0, 'onCost' => 0.004],
		]);

		self::assertSame(1, $heatmap->getLevel(2.0));
		self::assertSame(2, $heatmap->getLevel(4.131));
		self::assertSame(2, $heatmap->getLevel(4.134));
		self::assertNull($heatmap->getLevel(0.0));
		self::assertNull($heatmap->getLevel(0.004));
	}

	public function testEmptyAndSingleValuePortfolios(): void
	{
		self::assertNull((new DividendYieldHeatmap([]))->getLevel(0.0));
		$heatmap = new DividendYieldHeatmap(['a' => ['current' => 4.0, 'onCost' => 4.0]]);
		self::assertSame(2, $heatmap->getLevel(4.0));
	}

}
