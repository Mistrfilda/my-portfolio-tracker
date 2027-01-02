<?php

declare(strict_types = 1);

namespace App\Admin;

use App\Doctrine\NoEntityFoundException;
use App\Security\TwoFactor\TwoFactorLogin;
use Nette\Security\AuthenticationException;
use Nette\Security\Authenticator;
use Nette\Security\IdentityHandler;
use Nette\Security\IIdentity;
use Nette\Security\Passwords;
use Nette\Security\SimpleIdentity;
use SensitiveParameter;

class AppAdminAuthenticator implements Authenticator, IdentityHandler
{

	public function __construct(
		private AppAdminRepository $appAdminRepository,
		private Passwords $passwords,
		private TwoFactorLogin $twoFactorLogin,
	)
	{
	}

	/**
	 * @throws AuthenticationException
	 */
	public function authenticate(string $user, #[SensitiveParameter] string $password): IIdentity
	{
		$this->twoFactorLogin->cancel();
		try {
			$user = $this->appAdminRepository->findByUsername($user);
		} catch (NoEntityFoundException) {
			throw new AuthenticationException('User not found');
		}

		if (!$this->passwords->verify($password, $user->getPassword())) {
			throw new AuthenticationException('Invalid password');
		}

		$this->twoFactorLogin->checkAfterPassword($user);
		return new AppAdminIdentity($user);
	}

	public function sleepIdentity(IIdentity $identity): IIdentity
	{
		return $identity;
	}

	public function wakeupIdentity(IIdentity $identity): IIdentity|null
	{
		$id = $identity->getId();
		if (!is_string($id) || !$identity instanceof SimpleIdentity) {
			return null;
		}

		// Sessions created before versioning are valid until the first invalidation.
		$version = $identity instanceof AppAdminIdentity ? $identity->sessionVersion : 0;
		return $this->appAdminRepository->hasSessionVersion($id, $version) ? $identity : null;
	}

	public function getGuestIdentity(): IIdentity|null
	{
		return null;
	}

}
