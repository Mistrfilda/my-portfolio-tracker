<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor;

use App\Admin\AppAdmin;
use SensitiveParameter;

final readonly class LoginChallenge
{

	public function __construct(
		public string $accountId,
		#[SensitiveParameter] public string $binding,
		public int $expiresAt,
	)
	{
	}

	public static function create(
		AppAdmin $account,
		TwoFactorAuthentication $authentication,
		#[SensitiveParameter] string $sessionId,
		int $expiresAt,
	): self
	{
		return new self($account->getIdToString(), self::bind($account, $authentication, $sessionId), $expiresAt);
	}

	public function matches(
		AppAdmin $account,
		TwoFactorAuthentication $authentication,
		#[SensitiveParameter] string $sessionId,
	): bool
	{
		return $this->accountId === $account->getIdToString()
			&& hash_equals($this->binding, self::bind($account, $authentication, $sessionId));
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
