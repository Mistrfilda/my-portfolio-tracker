<?php

declare(strict_types = 1);

namespace App\Notification;

use App\Admin\AppAdmin;
use App\Doctrine\BaseRepository;
use App\Doctrine\LockModeEnum;
use App\Doctrine\NoEntityFoundException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\QueryBuilder;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Utils\Json;
use Ramsey\Uuid\UuidInterface;

/**
 * @extends BaseRepository<Notification>
 */
class NotificationRepository extends BaseRepository
{

	/** @return list<Notification> */
	public function findForDesktop(
		AppAdmin $recipient,
		ImmutableDateTime $since,
		string|null $afterId,
		ImmutableDateTime $before,
		int $limit,
	): array
	{
		$qb = $this->desktopQuery($recipient, $before);
		if ($afterId === null) {
			$qb->andWhere('notification.createdAt >= :since');
		} else {
			$qb->andWhere(
				'notification.createdAt > :since OR (notification.createdAt = :since AND notification.id > :afterId)',
			);
			$qb->setParameter('afterId', $afterId);
		}

		$qb->setParameter('since', $since);
		$qb->orderBy('notification.createdAt', 'ASC');
		$qb->addOrderBy('notification.id', 'ASC');
		$qb->setMaxResults($limit);
		return $qb->getQuery()->getResult();
	}

	/** @return list<Notification> */
	public function findDesktopHistory(
		AppAdmin $recipient,
		ImmutableDateTime $now,
		ImmutableDateTime|null $before,
		string|null $beforeId,
		int $limit,
	): array
	{
		$qb = $this->desktopQuery($recipient, $now);
		if ($before !== null) {
			$qb->andWhere(
				'notification.createdAt < :before OR (notification.createdAt = :before AND notification.id < :beforeId)',
			);
			$qb->setParameter('before', $before);
			$qb->setParameter('beforeId', $beforeId);
		}

		$qb->orderBy('notification.createdAt', 'DESC');
		$qb->addOrderBy('notification.id', 'DESC');
		$qb->setMaxResults($limit);
		return $qb->getQuery()->getResult();
	}

	private function desktopQuery(AppAdmin $recipient, ImmutableDateTime $now): QueryBuilder
	{
		$qb = $this->createQueryBuilder();
		$qb->andWhere(
			'notification.recipient = :recipient OR
				(notification.recipient IS NULL AND notification.notificationTypeEnum IN (:sharedTypes))',
		);
		$qb->setParameter('recipient', $recipient);
		$qb->setParameter('sharedTypes', [NotificationTypeEnum::NEW_DIVIDEND, NotificationTypeEnum::ASSET_TRENDS]);
		// Channels are stored as a flat JSON array. Match the entire quoted enum value.
		$qb->andWhere('notification.notificationChannels LIKE :channel');
		$qb->setParameter('channel', '%' . Json::encode(NotificationChannelEnum::DESKTOP->value) . '%');
		$qb->andWhere('notification.createdAt < :now');
		$qb->setParameter('now', $now);
		return $qb;
	}

	public function getById(UuidInterface $id, LockModeEnum|null $lockMode = null): Notification
	{
		$qb = $this->doctrineRepository->createQueryBuilder('notification');
		$qb->where($qb->expr()->eq('notification.id', ':id'));
		$qb->setParameter('id', $id);
		try {
			$query = $qb->getQuery();
			if ($lockMode !== null) {
				$query->setLockMode($lockMode->value);
			}

			$result = $query->getSingleResult();
			assert($result instanceof Notification);

			return $result;
		} catch (NoResultException $e) {
			throw new NoEntityFoundException(previous: $e);
		}
	}

	/**
	 * @return array<Notification>
	 */
	public function findAll(): array
	{
		return $this->doctrineRepository->findAll();
	}

	/**
	 * @param array<UuidInterface> $ids
	 * @return array<Notification>
	 */
	public function findByIds(array $ids): array
	{
		if (count($ids) === 0) {
			return [];
		}

		$qb = $this->doctrineRepository->createQueryBuilder('notification');
		$qb->andWhere($qb->expr()->in('notification.id', $ids));

		return $qb->getQuery()->getResult();
	}

	public function createQueryBuilder(): QueryBuilder
	{
		return $this->doctrineRepository->createQueryBuilder('notification');
	}

}
