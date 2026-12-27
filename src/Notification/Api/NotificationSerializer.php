<?php

declare(strict_types = 1);

namespace App\Notification\Api;

use App\Notification\Notification;
use App\Notification\NotificationParameterEnum;
use App\Notification\NotificationTypeEnum;
use App\Utils\TypeValidator;
use InvalidArgumentException;
use const DATE_ATOM;

class NotificationSerializer
{

	/** @return array<string, string> */
	public function serialize(Notification $notification): array
	{
		$type = $notification->getNotificationTypeEnum();
		[$title, $target] = match ($type) {
			NotificationTypeEnum::DESKTOP_TEST => ['Test oznámení', 'overview'],
			NotificationTypeEnum::NEW_DIVIDEND => ['Nová dividenda', 'dividends'],
			NotificationTypeEnum::GOALS_UPDATES => ['Milník cíle portfolia', 'goals'],
			NotificationTypeEnum::PRICE_ALERT_UP => ['Růst ceny', 'stocks'],
			NotificationTypeEnum::PRICE_ALERT_DOWN => ['Pokles ceny', 'stocks'],
			NotificationTypeEnum::ASSET_TRENDS => $notification->getRecipient() === null
				? ['Výrazné pohyby cen', 'overview']
				: ['Vývoj Portu', 'portu'],
		};
		try {
			$body = $type === NotificationTypeEnum::ASSET_TRENDS
				? $this->trends($notification)
				: $notification->getMessage();
		} catch (InvalidArgumentException) {
			// A malformed report must not block all subsequent alerts for the account.
			$body = $title;
		}

		$body = trim(preg_replace('/\s+/u', ' ', str_replace('**', '', $body)) ?? '');
		return [
			'id' => $notification->getId()->toString(),
			'createdAt' => $notification->getCreatedAt()->format(DATE_ATOM),
			'title' => $title,
			'body' => $body === '' ? $title : mb_substr($body, 0, 240),
			'target' => $target,
		];
	}

	private function trends(Notification $notification): string
	{
		$days = TypeValidator::validateNullableInt(
			$notification->getParameter(NotificationParameterEnum::TREND_DAYS_THRESHOLD),
		);
		$changes = [];
		foreach (TypeValidator::validateArray($notification->getData()['trends'] ?? []) as $trend) {
			$row = TypeValidator::validateArray($trend);
			$change = TypeValidator::validateFloat($row['trend'] ?? null);
			$changes[] = [
				'weight' => abs($change),
				'text' => sprintf(
					'%s %s%s %%',
					TypeValidator::validateString($row['name'] ?? null),
					$change > 0 ? '+' : '',
					number_format($change, 2, ',', ' '),
				),
			];
		}

		usort($changes, static fn (array $a, array $b): int => $b['weight'] <=> $a['weight']);
		$summary = implode(' · ', array_column(array_slice($changes, 0, 3), 'text'));
		if ($days === null || $summary === '') {
			return $summary;
		}

		$unit = match ($days) {
			1 => 'den',
			2, 3, 4 => 'dny',
			default => 'dní',
		};
		return sprintf('Za %d %s · %s', $days, $unit, $summary);
	}

}
