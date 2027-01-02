<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor;

use App\Admin\AppAdmin;
use App\Doctrine\BaseRepository;
use Doctrine\ORM\QueryBuilder;

/** @extends BaseRepository<TwoFactorAuthentication> */
class TwoFactorAuthenticationRepository extends BaseRepository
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
