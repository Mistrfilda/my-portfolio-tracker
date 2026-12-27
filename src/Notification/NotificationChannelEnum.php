<?php

declare(strict_types = 1);

namespace App\Notification;

enum NotificationChannelEnum: string
{

	case DISCORD = 'discord';

	// Pulled by the authenticated client, independently of outbound delivery.
	case DESKTOP = 'desktop';

}
