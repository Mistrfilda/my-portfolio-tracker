<?php

declare(strict_types = 1);

namespace App\Stock\Broker;

use App\Admin\AppAdmin;
use App\Doctrine\BaseRepository;
use App\Doctrine\NoEntityFoundException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\QueryBuilder;
use Ramsey\Uuid\UuidInterface;

/**
 * @extends BaseRepository<StockBrokerAccount>
 */
class StockBrokerAccountRepository extends BaseRepository
{

	public function getById(UuidInterface $id): StockBrokerAccount
	{
		return $this->getByIdForAppAdmin($id, $this->currentAppAdminGetter->getAppAdmin());
	}

	public function getByIdForAppAdmin(UuidInterface $id, AppAdmin $appAdmin): StockBrokerAccount
	{
		$qb = $this->createQueryBuilder($appAdmin);
		$qb->andWhere('stockBrokerAccount.id = :id');
		$qb->setParameter('id', $id);

		try {
			$result = $qb->getQuery()->getSingleResult();
			assert($result instanceof StockBrokerAccount);

			return $result;
		} catch (NoResultException) {
			throw new NoEntityFoundException();
		}
	}

	/**
	 * @return array<StockBrokerAccount>
	 */
	public function findAllForAppAdmin(AppAdmin|null $appAdmin = null): array
	{
		$qb = $this->createQueryBuilder($appAdmin);
		$qb->addOrderBy('stockBrokerAccount.isDefault', 'DESC');
		$qb->addOrderBy('stockBrokerAccount.isActive', 'DESC');
		$qb->addOrderBy('stockBrokerAccount.name', 'ASC');

		/** @var array<StockBrokerAccount> $results */
		$results = $qb->getQuery()->getResult();

		return $results;
	}

	/**
	 * @return array<StockBrokerAccount>
	 */
	public function findActiveForAppAdmin(AppAdmin|null $appAdmin = null): array
	{
		$qb = $this->createQueryBuilder($appAdmin);
		$qb->andWhere('stockBrokerAccount.isActive = :isActive');
		$qb->setParameter('isActive', true);
		$qb->addOrderBy('stockBrokerAccount.isDefault', 'DESC');
		$qb->addOrderBy('stockBrokerAccount.name', 'ASC');

		/** @var array<StockBrokerAccount> $results */
		$results = $qb->getQuery()->getResult();

		return $results;
	}

	public function findDefaultForAppAdmin(AppAdmin|null $appAdmin = null): StockBrokerAccount|null
	{
		$qb = $this->createQueryBuilder($appAdmin);
		$qb->andWhere('stockBrokerAccount.isDefault = :isDefault');
		$qb->andWhere('stockBrokerAccount.isActive = :isActive');
		$qb->setParameter('isDefault', true);
		$qb->setParameter('isActive', true);
		$qb->setMaxResults(1);

		$result = $qb->getQuery()->getOneOrNullResult();
		if ($result === null) {
			return null;
		}

		assert($result instanceof StockBrokerAccount);

		return $result;
	}

	/**
	 * @return array<string, string>
	 */
	public function findPairsForAdminSelect(
		AppAdmin|null $appAdmin = null,
		StockBrokerAccount|null $includeAccount = null,
	): array
	{
		$pairs = [];
		foreach ($this->findActiveForAppAdmin($appAdmin) as $account) {
			$pairs[$account->getId()->toString()] = $account->getDisplayLabel();
		}

		if ($includeAccount !== null && !isset($pairs[$includeAccount->getId()->toString()])) {
			$pairs[$includeAccount->getId()->toString()] = sprintf(
				'%s (neaktivní)',
				$includeAccount->getDisplayLabel(),
			);
		}

		return $pairs;
	}

	public function createQueryBuilder(AppAdmin|null $appAdmin = null): QueryBuilder
	{
		$qb = $this->doctrineRepository->createQueryBuilder('stockBrokerAccount');
		$this->addAppAdminToQueryBuilder(
			$qb,
			'stockBrokerAccount',
			$appAdmin ?? $this->currentAppAdminGetter->getAppAdmin(),
		);

		return $qb;
	}

	public function createQueryBuilderForDatagrid(): QueryBuilder
	{
		$qb = $this->createQueryBuilder();
		$qb->addOrderBy('stockBrokerAccount.isDefault', 'DESC');
		$qb->addOrderBy('stockBrokerAccount.isActive', 'DESC');
		$qb->addOrderBy('stockBrokerAccount.name', 'ASC');

		return $qb;
	}

}
