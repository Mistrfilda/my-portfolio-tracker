<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor;

use InvalidArgumentException;

final readonly class TwoFactorConfig
{

	public function __construct(
		public bool $enabled,
		public int $challengeExpirationMinutes,
		public int $maxAttempts,
		public int $attemptWindowMinutes,
		public int $recoveryCodesCount,
	)
	{
		if (
			$challengeExpirationMinutes < 1 || $maxAttempts < 1 || $attemptWindowMinutes < 1
			|| $recoveryCodesCount < 1 || $recoveryCodesCount > 50
		) {
			throw new InvalidArgumentException('Invalid two-factor authentication settings.');
		}
	}

}
