<?php

declare(strict_types = 1);

namespace App\Test\Unit\Stock\Broker;

use App\Admin\AppAdmin;
use App\Admin\CurrentAppAdminGetter;
use App\Currency\CurrencyEnum;
use App\Stock\Broker\StockBrokerAccount;
use App\Stock\Broker\StockBrokerAccountFacade;
use App\Stock\Broker\StockBrokerAccountRepository;
use App\Stock\Broker\StockBrokerAccountTypeEnum;
use App\Stock\Broker\StockBrokerProviderEnum;
use Doctrine\ORM\EntityManagerInterface;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use PHPUnit\Framework\TestCase;

class StockBrokerAccountFacadeTest extends TestCase
{

	public function testCreatesBrokerAccountWithFallbackNameAndClearsPreviousDefault(): void
	{
		$now = new ImmutableDateTime('2026-12-13 10:00:00');
		$owner = $this->createStub(AppAdmin::class);
		$existingDefault = new StockBrokerAccount(
			$owner,
			StockBrokerProviderEnum::IBKR,
			'Broker A',
			StockBrokerAccountTypeEnum::STANDARD,
			CurrencyEnum::USD,
			null,
			true,
			true,
			$now->deductDaysFromDatetime(10),
		);

		$repository = $this->createStub(StockBrokerAccountRepository::class);
		$repository->method('findAllForAppAdmin')->willReturn([$existingDefault]);

		$entityManager = $this->createMock(EntityManagerInterface::class);
		$entityManager->expects(self::once())->method('persist')->with(self::isInstanceOf(StockBrokerAccount::class));
		$entityManager->expects(self::once())->method('flush');

		$datetimeFactory = $this->createStub(DatetimeFactory::class);
		$datetimeFactory->method('createNow')->willReturn($now);

		$currentAdminGetter = $this->createStub(CurrentAppAdminGetter::class);
		$currentAdminGetter->method('getAppAdmin')->willReturn($owner);

		$facade = new StockBrokerAccountFacade($repository, $entityManager, $datetimeFactory, $currentAdminGetter);

		$account = $facade->create(
			StockBrokerProviderEnum::OTHER,
			'   ',
			StockBrokerAccountTypeEnum::STANDARD,
			CurrencyEnum::GBP,
			'  Test account  ',
			true,
			true,
		);

		self::assertSame('Jiný', $account->getName());
		self::assertSame('Test account', $account->getNotes());
		self::assertTrue($account->isDefault());
		self::assertFalse($existingDefault->isDefault());
		self::assertSame('Jiný', $account->getDisplayLabel());
		self::assertSame([
			'id' => $account->getId()->toString(),
			'name' => 'Jiný',
			'provider' => 'other',
			'providerLabel' => 'Jiný',
			'accountType' => 'standard',
			'defaultCurrency' => 'GBP',
			'isDefault' => true,
			'notes' => 'Test account',
		], $account->toProfileArray());
	}

	public function testInactiveAccountCannotRemainDefaultAndDipAccountShowsTypeInDisplayLabel(): void
	{
		$now = new ImmutableDateTime('2026-12-13 10:00:00');
		$owner = $this->createStub(AppAdmin::class);
		$account = new StockBrokerAccount(
			$owner,
			StockBrokerProviderEnum::OTHER,
			'Broker B',
			StockBrokerAccountTypeEnum::DIP,
			CurrencyEnum::CZK,
			null,
			true,
			true,
			$now->deductDaysFromDatetime(1),
		);

		self::assertSame('Broker B (DIP)', $account->getDisplayLabel());

		$repository = $this->createStub(StockBrokerAccountRepository::class);
		$repository->method('getById')->willReturn($account);

		$entityManager = $this->createMock(EntityManagerInterface::class);
		$entityManager->expects(self::once())->method('flush');

		$datetimeFactory = $this->createStub(DatetimeFactory::class);
		$datetimeFactory->method('createNow')->willReturn($now);

		$facade = new StockBrokerAccountFacade(
			$repository,
			$entityManager,
			$datetimeFactory,
			$this->createStub(CurrentAppAdminGetter::class),
		);

		$updated = $facade->update(
			$account->getId(),
			StockBrokerProviderEnum::OTHER,
			'Broker B',
			StockBrokerAccountTypeEnum::DIP,
			CurrencyEnum::CZK,
			null,
			true,
			false,
		);

		self::assertFalse($updated->isActive());
		self::assertFalse($updated->isDefault());
	}

}
