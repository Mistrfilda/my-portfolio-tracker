<?php

declare(strict_types = 1);

namespace App\Notification;

use App\Admin\AppAdmin;
use App\Notification\RabbitMQ\NotificationMessage;
use App\Notification\RabbitMQ\NotificationProducer;
use Doctrine\ORM\EntityManagerInterface;
use Mistrfilda\Datetime\DatetimeFactory;

class NotificationFacade
{

	public function __construct(
		private NotificationProducer $notificationProducer,
		private EntityManagerInterface $entityManager,
		private DatetimeFactory $datetimeFactory,
	)
	{
	}

	/**
	 * Create a shared market notification containing no personal portfolio data.
	 *
	 * @param array<NotificationChannelEnum> $notificationChannels
	 * @param array<string, mixed> $data
	 */
	public function create(
		NotificationTypeEnum $notificationTypeEnum,
		array $notificationChannels,
		string $message,
		NotificationParameters|null $notificationParameters = null,
		array $data = [],
	): void
	{
		$notification = $this->createPending(
			$notificationTypeEnum,
			$notificationChannels,
			$message,
			$notificationParameters,
			$data,
		);
		$this->publish($notification);
	}

	/**
	 * Store a shared market notification in the caller's transaction. Publish it only after commit.
	 *
	 * @param array<NotificationChannelEnum> $notificationChannels
	 * @param array<string, mixed> $data
	 */
	public function createPending(
		NotificationTypeEnum $notificationTypeEnum,
		array $notificationChannels,
		string $message,
		NotificationParameters|null $notificationParameters = null,
		array $data = [],
	): Notification
	{
		$notification = new Notification(
			$notificationTypeEnum,
			$notificationChannels,
			$message,
			$this->datetimeFactory->createNow(),
			$data,
		);

		$this->persist($notification, $notificationParameters);
		return $notification;
	}

	/**
	 * @param array<NotificationChannelEnum> $notificationChannels
	 * @param array<string, mixed> $data
	 */
	public function createForRecipient(
		AppAdmin $recipient,
		NotificationTypeEnum $notificationTypeEnum,
		array $notificationChannels,
		string $message,
		NotificationParameters|null $notificationParameters = null,
		array $data = [],
	): void
	{
		$notification = $this->createPendingForRecipient(
			$recipient,
			$notificationTypeEnum,
			$notificationChannels,
			$message,
			$notificationParameters,
			$data,
		);
		$this->publish($notification);
	}

	/**
	 * Store a personal notification in the caller's transaction. Publish it only after commit.
	 *
	 * @param array<NotificationChannelEnum> $notificationChannels
	 * @param array<string, mixed> $data
	 */
	public function createPendingForRecipient(
		AppAdmin $recipient,
		NotificationTypeEnum $notificationTypeEnum,
		array $notificationChannels,
		string $message,
		NotificationParameters|null $notificationParameters = null,
		array $data = [],
	): Notification
	{
		$notification = new Notification(
			$notificationTypeEnum,
			$notificationChannels,
			$message,
			$this->datetimeFactory->createNow(),
			$data,
			$recipient,
		);

		$this->persist($notification, $notificationParameters);
		return $notification;
	}

	private function persist(
		Notification $notification,
		NotificationParameters|null $notificationParameters,
	): void
	{
		if ($notificationParameters !== null) {
			foreach ($notificationParameters->getParameters() as $key => $value) {
				$notification->addParameter(NotificationParameterEnum::from($key), $value);
			}
		}

		$this->entityManager->persist($notification);
		$this->entityManager->flush();
	}

	public function publish(Notification $notification): void
	{
		if ($notification->getNotificationChannels() === [NotificationChannelEnum::DESKTOP]) {
			return;
		}

		$this->entityManager->refresh($notification);
		$rabbitMQMessage = $notification->getRabbitMqMessage();
		assert($rabbitMQMessage instanceof NotificationMessage);
		$this->notificationProducer->publish($rabbitMQMessage);
	}

}
