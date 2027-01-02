<?php

declare(strict_types = 1);

namespace App\Admin;

use App\Doctrine\BaseAppAdminRepository;
use App\Doctrine\NoEntityFoundException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\QueryBuilder;
use Ramsey\Uuid\UuidInterface;
use function assert;

/**
 * @extends BaseAppAdminRepository<AppAdmin>
 */
class AppAdminRepository extends BaseAppAdminRepository
{

	public function hasSessionVersion(string $id, int $version): bool
	{
		return $this->entityManager->getConnection()->fetchOne(
			'SELECT 1 FROM app_admin WHERE id = ? AND session_version = ?',
			[$id, $version],
		) !== false;
	}

	public function findById(UuidInterface $appAdminId): AppAdmin
	{
		$qb = $this->doctrineRepository->createQueryBuilder('appAdmin');

		$qb->andWhere($qb->expr()->eq('appAdmin.id', ':id'));
		$qb->setParameter('id', $appAdminId);

		try {
			$result = $qb->getQuery()->getSingleResult();
			assert($result instanceof AppAdmin);

			return $result;
		} catch (NoResultException) {
			throw new NoEntityFoundException();
		}
	}

	public function findByUsername(string $username): AppAdmin
	{
		$qb = $this->doctrineRepository->createQueryBuilder('appAdmin');

		$qb->andWhere($qb->expr()->eq('appAdmin.username', ':username'));
		$qb->setParameter('username', $username);

		try {
			$result = $qb->getQuery()->getSingleResult();
			assert($result instanceof AppAdmin);

			return $result;
		} catch (NoResultException) {
			throw new NoEntityFoundException();
		}
	}

	public function findByEmail(string $email): AppAdmin
	{
		$qb = $this->doctrineRepository->createQueryBuilder('appAdmin');

		$qb->andWhere($qb->expr()->eq('appAdmin.email', ':email'));
		$qb->setParameter('email', $email);

		try {
			$result = $qb->getQuery()->getSingleResult();
			assert($result instanceof AppAdmin);

			return $result;
		} catch (NoResultException) {
			throw new NoEntityFoundException();
		}
	}

	public function getCount(): int
	{
		$qb = $this->doctrineRepository->createQueryBuilder('appAdmin');
		$qb->select('count(appAdmin.id)');
		$result = $qb->getQuery()->getSingleScalarResult();
		assert(is_scalar($result));

		return (int) $result;
	}

	/** @return array<AppAdmin> */
	public function findAll(): array
	{
		return $this->createQueryBuilder()->getQuery()->getResult();
	}

	public function createQueryBuilder(): QueryBuilder
	{
		return $this->doctrineRepository->createQueryBuilder('appAdmin');
	}

}
