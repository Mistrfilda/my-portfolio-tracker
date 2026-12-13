<?php

declare(strict_types = 1);

namespace App\Stock\Broker;

use App\Admin\AppAdmin;
use App\Admin\CurrentAppAdminGetter;
use App\Currency\CurrencyEnum;
use Doctrine\ORM\EntityManagerInterface;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Ramsey\Uuid\UuidInterface;

class StockBrokerAccountFacade
{

	public function __construct(
		private readonly StockBrokerAccountRepository $repository,
		private readonly EntityManagerInterface $entityManager,
		private readonly DatetimeFactory $datetimeFactory,
		private readonly CurrentAppAdminGetter $currentAppAdminGetter,
	)
	{
	}

	public function create(
		StockBrokerProviderEnum $provider,
		string $name,
		StockBrokerAccountTypeEnum $accountType,
		CurrencyEnum|null $defaultCurrency,
		string|null $notes,
		bool $isDefault,
		bool $isActive,
	): StockBrokerAccount
	{
		$appAdmin = $this->currentAppAdminGetter->getAppAdmin();
		$now = $this->datetimeFactory->createNow();

		if ($isDefault) {
			$this->clearOtherDefaults($appAdmin, null, $now);
		}

		$account = new StockBrokerAccount(
			$appAdmin,
			$provider,
			$name,
			$accountType,
			$defaultCurrency,
			$notes,
			$isDefault && $isActive,
			$isActive,
			$now,
		);

		$this->entityManager->persist($account);
		$this->entityManager->flush();

		return $account;
	}

	public function update(
		UuidInterface $id,
		StockBrokerProviderEnum $provider,
		string $name,
		StockBrokerAccountTypeEnum $accountType,
		CurrencyEnum|null $defaultCurrency,
		string|null $notes,
		bool $isDefault,
		bool $isActive,
	): StockBrokerAccount
	{
		$account = $this->repository->getById($id);
		$now = $this->datetimeFactory->createNow();

		if ($isDefault && $isActive) {
			$this->clearOtherDefaults($account->getAppAdmin(), $account->getId(), $now);
		}

		$account->update(
			$provider,
			$name,
			$accountType,
			$defaultCurrency,
			$notes,
			$isDefault && $isActive,
			$isActive,
			$now,
		);

		$this->entityManager->flush();

		return $account;
	}

	public function delete(UuidInterface $id): void
	{
		$account = $this->repository->getById($id);
		$this->entityManager->remove($account);
		$this->entityManager->flush();
	}

	private function clearOtherDefaults(
		AppAdmin $appAdmin,
		UuidInterface|null $excludeId,
		ImmutableDateTime $now,
	): void
	{
		foreach ($this->repository->findAllForAppAdmin($appAdmin) as $existing) {
			if (!$existing->isDefault()) {
				continue;
			}

			if ($excludeId !== null && $existing->getId()->equals($excludeId)) {
				continue;
			}

			$existing->clearDefault($now);
		}
	}

}
