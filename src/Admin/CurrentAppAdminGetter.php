<?php

declare(strict_types = 1);

namespace App\Admin;

use Nette\Security\IIdentity;
use Nette\Security\User;
use Ramsey\Uuid\Uuid;
use SensitiveParameter;

class CurrentAppAdminGetter
{

	private User $user;

	private AppAdminRepository $appAdminRepository;

	private AppAdmin|null $apiAppAdmin = null;

	private bool $apiRequest = false;

	public function __construct(User $user, AppAdminRepository $appAdminRepository)
	{
		$this->user = $user;
		$this->appAdminRepository = $appAdminRepository;
	}

	public function setApiAppAdmin(AppAdmin $appAdmin): void
	{
		$this->apiAppAdmin = $appAdmin;
	}

	public function isLoggedIn(): bool
	{
		return $this->apiAppAdmin !== null || (!$this->apiRequest && $this->user->isLoggedIn());
	}

	public function beginApiRequest(): void
	{
		$this->apiRequest = true;
		$this->apiAppAdmin = null;
	}

	public function endApiRequest(): void
	{
		$this->apiRequest = false;
		$this->apiAppAdmin = null;
	}

	public function getAppAdmin(): AppAdmin
	{
		if ($this->apiAppAdmin !== null) {
			return $this->apiAppAdmin;
		}

		if ($this->apiRequest || !$this->user->isLoggedIn() || $this->user->getIdentity() === null) {
			throw new AppAdminNotLoggedInException();
		}

		assert(is_string($this->user->getIdentity()->getId()));

		return $this->appAdminRepository->findById(
			Uuid::fromString($this->user->getIdentity()->getId()),
		);
	}

	public function getAppAdminOrNull(): AppAdmin|null
	{
		if ($this->apiAppAdmin !== null) {
			return $this->apiAppAdmin;
		}

		if ($this->apiRequest || !$this->user->isLoggedIn() || $this->user->getIdentity() === null) {
			return null;
		}

		assert(is_string($this->user->getIdentity()->getId()));

		return $this->appAdminRepository->findById(
			Uuid::fromString($this->user->getIdentity()->getId()),
		);
	}

	public function login(string|IIdentity $username, #[SensitiveParameter] string|null $password = null): void
	{
		$this->user->login($username, $password);
		$this->user->setExpiration('12 hours');
	}

	public function logout(): void
	{
		$this->user->logout(true);
	}

}
