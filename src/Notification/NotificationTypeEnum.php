<?php

declare(strict_types = 1);

namespace App\Notification;

enum NotificationTypeEnum: string
{

	case DESKTOP_TEST = 'desktop_test';

	case NEW_DIVIDEND = 'new_dividend';

	case PRICE_ALERT_UP = 'price_alert_up';

	case PRICE_ALERT_DOWN = 'price_alert_down';

	case ASSET_TRENDS = 'asset_trends';

	case GOALS_UPDATES = 'goals_updates';

	public function getTitle(): string
	{
		return match ($this) {
			self::DESKTOP_TEST => 'Desktop notification test',
			self::NEW_DIVIDEND => 'New dividend',
			self::PRICE_ALERT_UP => 'Price alert up',
			self::PRICE_ALERT_DOWN => 'Price alert down',
			self::ASSET_TRENDS => 'Asset trends',
			self::GOALS_UPDATES => 'Goals update',
		};
	}

}
