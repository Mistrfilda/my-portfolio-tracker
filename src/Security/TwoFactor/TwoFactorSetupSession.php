<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor;

use App\Admin\AppAdmin;
use App\Utils\TypeValidator;
use Nette\Http\Session;

final readonly class TwoFactorSetupSession
{

	public function __construct(private Session $session, private TwoFactorConfig $config)
	{
	}

	public function store(AppAdmin $account, string $encryptedSecret): void
	{
		$this->session->getSection(self::class)->set(
			$this->binding($account),
			$encryptedSecret,
			$this->config->challengeExpirationMinutes . ' minutes',
		);
	}

	public function find(AppAdmin $account): string|null
	{
		return TypeValidator::validateNullableString(
			$this->session->getSection(self::class)->get($this->binding($account)),
		);
	}

	public function clear(): void
	{
		$this->session->getSection(self::class)->remove();
	}

	private function binding(AppAdmin $account): string
	{
		// Invalidate pending enrolment on account switch, re-login or password change.
		return hash('sha256', $account->getIdToString() . $this->session->getId() . $account->getPassword());
	}

}
