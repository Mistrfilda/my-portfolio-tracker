<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor;

use App\Admin\AppAdmin;
use App\OAuth2\Http\OAuthRateLimiter;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Security\Passwords;
use SensitiveParameter;

final readonly class TwoFactorAuthenticationFacade
{

	public function __construct(
		private TwoFactorConfig $config,
		private TwoFactorAuthenticationRepository $repository,
		private EntityManagerInterface $entityManager,
		private TwoFactorSetupSession $setup,
		private Passwords $passwords,
		private OAuthRateLimiter $limiter,
		private TotpSecretEncryptor $encryptor,
		private TotpService $totp,
		private DatetimeFactory $datetimeFactory,
	)
	{
	}

	public function beginSetup(AppAdmin $account, #[SensitiveParameter] string $password): bool
	{
		$this->checkAttempts($account, 'begin');
		if (
			!$this->passwords->verify($password, $account->getPassword())
			|| $this->repository->findForAccount($account) !== null
		) {
			return false;
		}

		$this->setup->store(
			$account,
			$this->encryptor->encrypt($this->totp->generateSecret(), $account->getIdToString()),
		);
		return true;
	}

	public function pendingSecret(AppAdmin $account): string|null
	{
		if (!$this->config->enabled || ($secret = $this->setup->find($account)) === null) {
			return null;
		}

		return $this->encryptor->decrypt($secret, $account->getIdToString());
	}

	/** @return list<string>|null */
	public function confirmSetup(AppAdmin $account, #[SensitiveParameter] string $code): array|null
	{
		$this->checkAttempts($account, 'confirm');
		$codes = $this->entityManager->wrapInTransaction(function () use ($account, $code): array|null {
			// Serialize changes even when this account has no two-factor row yet.
			$this->entityManager->refresh($account, LockMode::PESSIMISTIC_WRITE);
			$encryptedSecret = $this->setup->find($account);
			if ($encryptedSecret === null || $this->repository->findForAccount($account) !== null) {
				return null;
			}

			$secret = $this->encryptor->decrypt($encryptedSecret, $account->getIdToString());
			$step = $this->totp->verify($secret, $code);
			if ($step === null) {
				return null;
			}

			$now = $this->datetimeFactory->createNow();
			$authentication = new TwoFactorAuthentication($account, $encryptedSecret, $now, $step);
			$this->entityManager->persist($authentication);
			return $authentication->replaceRecoveryCodes($this->config->recoveryCodesCount, $this->passwords, $now);
		});
		if ($codes !== null) {
			$this->setup->clear();
		}

		return $codes;
	}

	/** @return list<string>|null */
	public function regenerateCodes(
		AppAdmin $account,
		#[SensitiveParameter] string $password,
		#[SensitiveParameter] string $code,
	): array|null
	{
		$this->checkAttempts($account, 'change');
		return $this->entityManager->wrapInTransaction(function () use ($account, $password, $code): array|null {
			$authentication = $this->authenticateChange($account, $password, $code, false);
			return $authentication?->replaceRecoveryCodes(
				$this->config->recoveryCodesCount,
				$this->passwords,
				$this->datetimeFactory->createNow(),
			);
		});
	}

	public function disable(
		AppAdmin $account,
		#[SensitiveParameter] string $password,
		#[SensitiveParameter] string $code,
	): bool
	{
		$this->checkAttempts($account, 'change');
		return $this->entityManager->wrapInTransaction(function () use ($account, $password, $code): bool {
			$authentication = $this->authenticateChange($account, $password, $code, true);
			if ($authentication === null) {
				return false;
			}

			$this->entityManager->remove($authentication);
			return true;
		});
	}

	private function authenticateChange(
		AppAdmin $account,
		#[SensitiveParameter] string $password,
		#[SensitiveParameter] string $code,
		bool $allowRecovery,
	): TwoFactorAuthentication|null
	{
		$this->entityManager->refresh($account, LockMode::PESSIMISTIC_WRITE);
		$authentication = $this->repository->findForAccount($account);
		if ($authentication === null || !$this->passwords->verify($password, $account->getPassword())) {
			return null;
		}

		if ($allowRecovery && preg_match('~^[0-9a-f]{4}(?:-[0-9a-f]{4}){4}$~iD', $code) === 1) {
			$valid = $authentication->consumeRecoveryCode($code, $this->passwords, $this->datetimeFactory->createNow());
			return $valid ? $authentication : null;
		}

		$secret = $this->encryptor->decrypt($authentication->getEncryptedSecret(), $account->getIdToString());
		$step = $this->totp->verify($secret, $code);
		return $step !== null && $authentication->acceptTimeStep($step) ? $authentication : null;
	}

	private function checkAttempts(AppAdmin $account, string $operation): void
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

}
