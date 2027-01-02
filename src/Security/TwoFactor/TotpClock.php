<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor;

use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Psr\Clock\ClockInterface;

final readonly class TotpClock implements ClockInterface
{

	public function __construct(private DatetimeFactory $datetimeFactory)
	{
	}

	public function now(): ImmutableDateTime
	{
		return $this->datetimeFactory->createNow();
	}

}
