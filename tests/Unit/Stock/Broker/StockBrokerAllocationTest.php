<?php

declare(strict_types = 1);

namespace App\Test\Unit\Stock\Broker;

use App\Stock\Broker\StockBrokerAllocation;
use PHPUnit\Framework\TestCase;

class StockBrokerAllocationTest extends TestCase
{

	public function testRepeatedPurchasesAndAccountsWithIdenticalNamesAreGroupedById(): void
	{
		$allocation = new StockBrokerAllocation();
		$labels = $allocation->addHolding(1000.0, [
			['id' => 'first', 'label' => 'Broker A', 'pieces' => 3],
			['id' => 'second', 'label' => 'Broker A', 'pieces' => 2],
			['id' => 'first', 'label' => 'Broker A', 'pieces' => 5],
		]);
		self::assertSame(['Broker A', 'Broker A [second]'], $labels);
		self::assertSame(1, $allocation->getTotals()['first']['positionsCount']);
		$allocation->addHolding(1000.0, [
			['id' => 'second', 'label' => 'Broker A', 'pieces' => 1],
			['id' => null, 'label' => null, 'pieces' => 3],
		]);
		self::assertSame(2, $allocation->getTotals()['second']['positionsCount']);
		self::assertSame(
			['Broker A' => 40.0, 'Unassigned' => 37.5, 'Broker A [second]' => 22.5],
			$allocation->getPercentages(2000.0),
		);
	}

}
