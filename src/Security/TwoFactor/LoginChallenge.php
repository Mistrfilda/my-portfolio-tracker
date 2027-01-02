<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor;

use App\Admin\AppAdmin;
use SensitiveParameter;

final readonly class LoginChallenge
{

	public string $accountId;

	private string $binding;

	public function __construct(
		AppAdmin $account,
		TwoFactorAuthentication $authentication,
		#[SensitiveParameter] string $sessionId,
		public int $expiresAt,
	)
	{
		$this->accountId = $account->getIdToString();
		$this->binding = self::bind($account, $authentication, $sessionId);
	}

	public function matches(
		AppAdmin $account,
		TwoFactorAuthentication $authentication,
		#[SensitiveParameter] string $sessionId,
	): bool
	{
		return hash_equals($this->binding, self::bind($account, $authentication, $sessionId));
	}

	private static function bind(
		AppAdmin $account,
		TwoFactorAuthentication $authentication,
		#[SensitiveParameter] string $sessionId,
	): string
	{
		// Invalidate the challenge after a session change, password reset or new TOTP enrolment.
		return hash_hmac(
			'sha256',
			$account->getIdToString() . $authentication->getIdToString() . $sessionId,
			$account->getPassword(),
		);
	}

}
