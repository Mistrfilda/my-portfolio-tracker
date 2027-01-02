<?php

declare(strict_types = 1);

namespace App\OAuth2\Authorization;

use App\Admin\AppAdmin;
use App\Admin\AppAdminRepository;
use App\Doctrine\NoEntityFoundException;
use App\Security\TwoFactor\LoginChallenge;
use App\Security\TwoFactor\TwoFactorAuthenticationRepository;
use App\Security\TwoFactor\TwoFactorConfig;
use App\Security\TwoFactor\TwoFactorVerification;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityNotFoundException;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Security\Passwords;
use Ramsey\Uuid\Uuid;
use SensitiveParameter;

class OAuthUserAuthenticator
{

	// A public dummy hash equalizes password verification for unknown usernames.
	private const string DUMMY_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi';

	public function __construct(
		private AppAdminRepository $users,
		private Passwords $passwords,
		private TwoFactorConfig $config,
		private TwoFactorAuthenticationRepository $pairings,
		private TwoFactorVerification $verification,
		private EntityManagerInterface $entityManager,
		private DatetimeFactory $datetimeFactory,
	)
	{
	}

	public function authenticate(string $username, #[SensitiveParameter] string $password): AppAdmin|null
	{
		try {
			$user = $this->users->findByUsername($username);
		} catch (NoEntityFoundException) {
			$user = null;
		}

		$valid = $this->passwords->verify($password, $user?->getPassword() ?? self::DUMMY_HASH);
		return $valid && $user !== null && !$user->isNewPasswordForced() ? $user : null;
	}

	/**
	 * Run inside the code issuance transaction. Only true permits issuing a code.
	 * False requires a new password check. A challenge requires another form submission.
	 */
	public function verifyForApproval(
		AppAdmin $user,
		string $pkceChallenge,
		LoginChallenge|null $challenge,
		#[SensitiveParameter] string $code,
	): bool|LoginChallenge
	{
		$verifiedPassword = $user->getPassword();
		try {
			$this->entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);
		} catch (EntityNotFoundException) {
			return false;
		}

		if ($user->isNewPasswordForced() || !hash_equals($verifiedPassword, $user->getPassword())) {
			return false;
		}

		$pairing = $this->config->enabled ? $this->pairings->findForAccount($user) : null;
		if ($pairing === null) {
			return $challenge === null;
		}

		// OAuth uses a single-use, cookie-protected transaction instead of a web session.
		$context = 'oauth:' . $pkceChallenge;
		$now = $this->datetimeFactory->createNow()->getTimestamp();
		if ($challenge === null) {
			return LoginChallenge::create(
				$user,
				$pairing,
				$context,
				$now + 60 * $this->config->challengeExpirationMinutes,
			);
		}

		if ($challenge->expiresAt <= $now || !$challenge->matches($user, $pairing, $context)) {
			return false;
		}

		$this->verification->checkAttempts($user, 'login');
		if (
			!$this->verification->consumeRecoveryCode($pairing, $code)
			&& !$this->verification->consumeTotp($user, $pairing, $code)
		) {
			// Returning normally commits the failed attempt to the shared rate limit.
			return $challenge;
		}

		$this->entityManager->flush();
		return true;
	}

	public function findActive(string $id): AppAdmin|null
	{
		if (!Uuid::isValid($id)) {
			return null;
		}

		try {
			$user = $this->users->findById(Uuid::fromString($id));
			return $user->isNewPasswordForced() ? null : $user;
		} catch (NoEntityFoundException) {
			return null;
		}
	}

}
