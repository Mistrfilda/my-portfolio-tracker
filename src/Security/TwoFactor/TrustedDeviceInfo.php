<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor;

use Mistrfilda\Datetime\Types\ImmutableDateTime;

final readonly class TrustedDeviceInfo
{

	public function __construct(
		public string $id,
		public string $name,
		public bool $current,
		public ImmutableDateTime|null $lastUsedAt,
		public ImmutableDateTime $expiresAt,
	)
	{
	}

}
