<?php

declare(strict_types = 1);

namespace App\Test\Integration\Stock;

use App\Admin\AppAdmin;
use App\Admin\CurrentAppAdminGetter;
use App\Stock\Broker\StockBrokerAccount;
use App\Stock\Broker\StockBrokerAccountTypeEnum;
use App\Stock\Broker\StockBrokerProviderEnum;
use App\Stock\Broker\UI\StockBrokerAccountGridFactory;
use App\Test\Integration\IntegrationTestCase;
use App\UI\Control\Datagrid\Column\IColumn;
use App\UI\Control\Datagrid\Sort\Sort;
use App\UI\Control\Datagrid\Sort\SortDirectionEnum;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;

class StockBrokerAccountGridTest extends IntegrationTestCase
{

	public function testColumnSortOverridesDefaultOrderUntilCleared(): void
	{
		$em = $this->getService(EntityManagerInterface::class);
		$now = $this->createDatetime();
		$owner = new AppAdmin('Grid', 'broker-grid', 'broker-grid@example.test', 'unused', $now, false, false);
		$em->persist($owner);
		$accounts = [];
		$providers = [
			'A' => StockBrokerProviderEnum::OTHER,
			'B' => StockBrokerProviderEnum::XTB,
			'C' => StockBrokerProviderEnum::IBKR,
		];
		foreach ($providers as $name => $provider) {
			$accounts[$name] = new StockBrokerAccount(
				$owner,
				$provider,
				$name,
				StockBrokerAccountTypeEnum::STANDARD,
				null,
				null,
				$name === 'B',
				true,
				$now,
			);
			$em->persist($accounts[$name]);
		}

		$em->flush();
		$admin = $this->getService(CurrentAppAdminGetter::class);
		$admin->beginApiRequest();
		try {
			$admin->setApiAppAdmin($owner);
			$source = $this->getService(StockBrokerAccountGridFactory::class)->create()->getDatasource();
			$name = $this->createStub(IColumn::class);
			$name->method('getColumn')->willReturn('name');
			$provider = $this->createStub(IColumn::class);
			$provider->method('getColumn')->willReturn('provider');
			$sorts = new ArrayCollection(['name' => new Sort($name), 'provider' => new Sort($provider)]);
			$filters = new ArrayCollection();
			$default = [$accounts['B'], $accounts['A'], $accounts['C']];
			self::assertSame($default, $source->getData(0, 10, $filters, $sorts));
			$sorts['name']->setSortDirection(SortDirectionEnum::DESC);
			self::assertSame(
				[$accounts['C'], $accounts['B'], $accounts['A']],
				$source->getData(0, 10, $filters, $sorts),
			);
			$sorts['name']->resetSortDirection();
			$sorts['provider']->setSortDirection(SortDirectionEnum::ASC);
			self::assertSame(
				[$accounts['C'], $accounts['A'], $accounts['B']],
				$source->getData(0, 10, $filters, $sorts),
			);
			$sorts['provider']->resetSortDirection();
			self::assertSame($default, $source->getData(0, 10, $filters, $sorts));
		} finally {
			$admin->endApiRequest();
		}
	}

}
