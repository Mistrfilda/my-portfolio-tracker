<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor;

use App\Admin\AppAdmin;
use App\OAuth2\Http\OAuthRateLimiter;
use LogicException;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Security\Passwords;
use SensitiveParameter;

final readonly class TwoFactorVerification
{

	public function __construct(
		private TwoFactorConfig $config,
		private OAuthRateLimiter $limiter,
		private TotpSecretEncryptor $encryptor,
		private TotpService $totp,
		private Passwords $passwords,
		private DatetimeFactory $datetimeFactory,
	)
	{
	}

	public function checkAttempts(AppAdmin $account, string $operation): void
	{
		if (!$this->config->enabled) {
			throw new LogicException('Two-factor authentication is disabled.');
		}

		if (!$this->limiter->allow(
			'totp:' . $operation . ':' . $account->getIdToString(),
			$this->config->maxAttempts,
			$this->config->attemptWindowMinutes * 60,
		)) {
			throw new TwoFactorAttemptsExceeded('Too many two-factor authentication attempts.');
		}
	}

	// Call under the account write lock so a code can only be consumed once.
	public function consumeTotp(
		AppAdmin $account,
		TwoFactorAuthentication $authentication,
		#[SensitiveParameter] string $code,
	): bool
	{
		// A rejected recovery code must not require access to the encryption key.
		if (strlen($code) !== 6) {
			return false;
		}

		$secret = $this->encryptor->decrypt($authentication->getEncryptedSecret(), $account->getIdToString());
		$step = $this->totp->verify($secret, $code);
		return $step !== null && $authentication->acceptTimeStep($step);
	}

	public function consumeRecoveryCode(
		TwoFactorAuthentication $authentication,
		#[SensitiveParameter] string $code,
	): bool
	{
		return $authentication->consumeRecoveryCode($code, $this->passwords, $this->datetimeFactory->createNow());
	}

}
