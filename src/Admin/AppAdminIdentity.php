<?php

declare(strict_types = 1);

namespace App\Admin;

use Nette\Security\SimpleIdentity;

final class AppAdminIdentity extends SimpleIdentity
{

	public readonly int $sessionVersion;

	public function __construct(AppAdmin $account)
	{
		parent::__construct($account->getIdToString());
		$this->sessionVersion = $account->getSessionVersion();
	}

}
