<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor;

use App\Admin\AppAdmin;
use App\OAuth2\Token\OAuthTokenStore;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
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
		private TwoFactorVerification $verification,
		private OAuthTokenStore $tokens,
		private TrustedDeviceCookie $devices,
		private TotpSecretEncryptor $encryptor,
		private TotpService $totp,
		private DatetimeFactory $datetimeFactory,
	)
	{
	}

	/** @return list<TrustedDeviceInfo> */
	public function trustedDevices(AppAdmin $account, TwoFactorAuthentication $authentication): array
	{
		if (!$this->devices->isAvailable()) {
			return [];
		}

		$devices = [];
		foreach ($authentication->activeDevices($this->datetimeFactory->createNow()) as $device) {
			$current = $this->devices->isCurrent($account, $device);
			$devices[] = new TrustedDeviceInfo(
				$device->getIdToString(),
				$device->getDeviceName() ?? ($current ? $this->devices->deviceName() : 'Neznámý prohlížeč'),
				$current,
				$device->getLastUsedAt(),
				$device->getExpiresAt(),
			);
		}

		usort(
			$devices,
			static fn (TrustedDeviceInfo $a, TrustedDeviceInfo $b): int => $a->current === $b->current
				? $b->expiresAt <=> $a->expiresAt
				: $b->current <=> $a->current,
		);
		return $devices;
	}

	public function forgetDevice(AppAdmin $account, string $deviceId): bool
	{
		if (!$this->devices->isAvailable()) {
			return false;
		}

		$device = $this->entityManager->wrapInTransaction(function () use ($account, $deviceId): TrustedDevice|null {
			$this->entityManager->refresh($account, LockMode::PESSIMISTIC_WRITE);
			return $this->repository->findForAccount($account)?->forgetDevice($deviceId);
		});
		if ($device === null) {
			return false;
		}

		$this->devices->forgetIfCurrent($account, $device);
		return true;
	}

	public function beginSetup(AppAdmin $account, #[SensitiveParameter] string $password): bool
	{
		$this->verification->checkAttempts($account, 'begin');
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
		$this->verification->checkAttempts($account, 'confirm');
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
			$codes = $authentication->replaceRecoveryCodes($this->config->recoveryCodesCount, $this->passwords, $now);
			$account->invalidateSessions();
			$this->tokens->revokeUser($account->getIdToString());
			return $codes;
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
		$this->verification->checkAttempts($account, 'change');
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
		$this->verification->checkAttempts($account, 'change');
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

		if ($allowRecovery && $this->verification->consumeRecoveryCode($authentication, $code)) {
			return $authentication;
		}

		return $this->verification->consumeTotp($account, $authentication, $code) ? $authentication : null;
	}

}
