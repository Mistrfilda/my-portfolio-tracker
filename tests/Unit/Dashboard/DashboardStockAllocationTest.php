<?php

declare(strict_types = 1);

namespace App\Test\Unit\Dashboard;

use App\Dashboard\DashboardValue;
use App\Dashboard\DashboardValueGroup;
use App\Dashboard\DashboardValueGroupEnum;
use App\Dashboard\UI\DashboardStockAllocation;
use PHPUnit\Framework\TestCase;

class DashboardStockAllocationTest extends TestCase
{

	public function testRemainderUsesUnroundedAmounts(): void
	{
		$allocation = new DashboardStockAllocation(
			$this->group(DashboardValueGroupEnum::TOTAL_VALUES, [850, 1_000]),
			$this->group(DashboardValueGroupEnum::STOCKS, [800, 100.6, 300.6, 60.6, 200.6]),
		);

		self::assertSame(80.0, $allocation->portfolioShare);
		self::assertSame(300, $allocation->currencies['USD']['amount']);
		self::assertSame(100, $allocation->currencies['CZK']['amount']);
		self::assertSame(200, $allocation->currencies['EUR']['amount']);
		self::assertSame(60, $allocation->currencies['GBP']['amount']);
		self::assertSame(137, $allocation->currencies['Ostatní']['amount']);
	}

	public function testEmptyPortfolioHasNoShareOrRemainder(): void
	{
		$allocation = new DashboardStockAllocation(
			$this->group(DashboardValueGroupEnum::TOTAL_VALUES, [0, 0]),
			$this->group(DashboardValueGroupEnum::STOCKS, [0, 0, 0, 0, 0]),
		);

		self::assertNull($allocation->portfolioShare);
		self::assertArrayNotHasKey('Ostatní', $allocation->currencies);
	}

	/**
	 * @param list<float> $amounts
	 */
	private function group(DashboardValueGroupEnum $name, array $amounts): DashboardValueGroup
	{
		return new DashboardValueGroup(
			$name,
			$name->heading(),
			positions: array_map(
				static fn (float $amount): DashboardValue => new DashboardValue('', '', 'blue', amount: $amount),
				$amounts,
			),
		);
	}

}
