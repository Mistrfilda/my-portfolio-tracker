<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor;

use App\Doctrine\CreatedAt;
use App\Doctrine\Entity;
use App\Doctrine\Uuid;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Security\Passwords;
use SensitiveParameter;

#[ORM\Entity]
#[ORM\Table('two_factor_recovery_code')]
class RecoveryCode implements Entity
{

	use Uuid;
	use CreatedAt;

	#[ORM\ManyToOne(targetEntity: TwoFactorAuthentication::class, inversedBy: 'recoveryCodes')]
	#[ORM\JoinColumn(name: 'two_factor_authentication_id', nullable: false, onDelete: 'CASCADE')]
	private TwoFactorAuthentication $authentication;

	#[ORM\Column(type: Types::STRING)]
	private string $codeHash;

	#[ORM\Column(type: 'datetime_immutable', nullable: true)]
	private ImmutableDateTime|null $usedAt = null;

	public function __construct(TwoFactorAuthentication $authentication, string $codeHash, ImmutableDateTime $now)
	{
		$this->authentication = $authentication;
		$this->codeHash = $codeHash;
		$this->createdAt = $now;
	}

	public function consume(#[SensitiveParameter] string $code, Passwords $passwords, ImmutableDateTime $now): bool
	{
		if ($this->usedAt !== null || !$passwords->verify($code, $this->codeHash)) {
			return false;
		}

		$this->usedAt = $now;
		return true;
	}

}
