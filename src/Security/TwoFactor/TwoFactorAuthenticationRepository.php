<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor;

use App\Admin\AppAdmin;
use App\Doctrine\BaseAppAdminRepository;
use Doctrine\ORM\QueryBuilder;

/** @extends BaseAppAdminRepository<TwoFactorAuthentication> */
class TwoFactorAuthenticationRepository extends BaseAppAdminRepository
{

	public function findForAccount(AppAdmin $account): TwoFactorAuthentication|null
	{
		return $this->doctrineRepository->findOneBy(['appAdmin' => $account]);
	}

	public function createQueryBuilder(): QueryBuilder
	{
		return $this->doctrineRepository->createQueryBuilder('twoFactorAuthentication');
	}

}
