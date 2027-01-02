<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor;

use App\Admin\AppAdmin;
use App\Admin\AppAdminRepository;
use App\Doctrine\NoEntityFoundException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Http\Session;
use Nette\Security\AuthenticationException;
use Nette\Security\SimpleIdentity;
use Ramsey\Uuid\Uuid;
use SensitiveParameter;

final readonly class TwoFactorLogin
{

	public function __construct(
		private TwoFactorConfig $config,
		private Session $session,
		private AppAdminRepository $accounts,
		private TwoFactorAuthenticationRepository $repository,
		private EntityManagerInterface $entityManager,
		private TwoFactorVerification $verification,
		private TrustedDeviceCookie $devices,
		private DatetimeFactory $datetimeFactory,
	)
	{
	}

	/**
	 * @throws TwoFactorRequired when Nette must wait for the second factor before creating the identity.
	 * @throws AuthenticationException if the password changed during login.
	 */
	public function checkAfterPassword(AppAdmin $account): void
	{
		if (!$this->config->enabled) {
			return;
		}

		$authentication = $this->entityManager->wrapInTransaction(
			function () use ($account): TwoFactorAuthentication|null {
				$verifiedPassword = $account->getPassword();
				$this->entityManager->refresh($account, LockMode::PESSIMISTIC_WRITE);
				if (!hash_equals($verifiedPassword, $account->getPassword())) {
					throw new AuthenticationException('Password changed during login.');
				}

				$authentication = $this->repository->findForAccount($account);
				if ($authentication === null || $this->devices->verifyAndRotate($account, $authentication)) {
					return null;
				}

				return $authentication;
			},
		);
		if ($authentication === null) {
			return;
		}

		$this->session->regenerateId();
		$minutes = $this->config->challengeExpirationMinutes;
		$challenge = new LoginChallenge(
			$account,
			$authentication,
			$this->session->getId(),
			$this->datetimeFactory->createNow()->getTimestamp() + $minutes * 60,
		);
		$this->session->getSection(self::class)->set('challenge', $challenge, $minutes . ' minutes');

		throw new TwoFactorRequired('Second factor required.');
	}

	public function isPending(): bool
	{
		return $this->pending() !== null;
	}

	public function cancel(): void
	{
		$this->session->getSection(self::class)->remove();
	}

	public function confirm(#[SensitiveParameter] string $code, bool $remember): SimpleIdentity|null
	{
		$challenge = $this->pending();
		if ($challenge === null) {
			return null;
		}

		try {
			$account = $this->accounts->findById(Uuid::fromString($challenge->accountId));
		} catch (NoEntityFoundException) {
			$this->cancel();
			return null;
		}

		// Count attempts outside the transaction and across all challenges for this account.
		$this->verification->checkAttempts($account, 'login');
		$valid = $this->entityManager->wrapInTransaction(
			function () use ($challenge, $account, $code, $remember): bool {
				$this->entityManager->refresh($account, LockMode::PESSIMISTIC_WRITE);
				$authentication = $this->repository->findForAccount($account);
				if (
					$authentication === null
					|| $this->pending() === null
					|| !$challenge->matches($account, $authentication, $this->session->getId())
				) {
					$this->cancel();
					return false;
				}

				if ($this->verification->consumeRecoveryCode($authentication, $code)) {
					return true;
				}

				if (!$this->verification->consumeTotp($account, $authentication, $code)) {
					return false;
				}

				if ($remember) {
					$this->devices->remember($account, $authentication);
				}

				return true;
			},
		);
		if (!$valid) {
			return null;
		}

		$this->cancel();
		return new SimpleIdentity($account->getIdToString());
	}

	private function pending(): LoginChallenge|null
	{
		if (!$this->config->enabled) {
			return null;
		}

		$challenge = $this->session->getSection(self::class)->get('challenge');
		if (
			!$challenge instanceof LoginChallenge
			|| $challenge->expiresAt <= $this->datetimeFactory->createNow()->getTimestamp()
		) {
			return null;
		}

		return $challenge;
	}

}
