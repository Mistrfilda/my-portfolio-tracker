<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor;

use App\Doctrine\Entity;
use App\Doctrine\Uuid;
use Doctrine\ORM\Mapping as ORM;
use Mistrfilda\Datetime\Types\ImmutableDateTime;

#[ORM\Entity]
#[ORM\Table('two_factor_trusted_device')]
class TrustedDevice implements Entity
{

	use Uuid;

	public function __construct(
		#[ORM\ManyToOne(targetEntity: TwoFactorAuthentication::class, inversedBy: 'trustedDevices')]
		#[ORM\JoinColumn(name: 'two_factor_authentication_id', nullable: false, onDelete: 'CASCADE')]
		private TwoFactorAuthentication $authentication,
		#[ORM\Column(length: 64, unique: true)]
		private string $tokenHash,
		#[ORM\Column(type: 'datetime_immutable')]
		private ImmutableDateTime $expiresAt,
		#[ORM\Column(length: 64, nullable: true)]
		private string|null $deviceName,
		#[ORM\Column(type: 'datetime_immutable', nullable: true)]
		private ImmutableDateTime|null $lastUsedAt,
	)
	{
	}

	public function getExpiresAt(): ImmutableDateTime
	{
		return $this->expiresAt;
	}

	public function getDeviceName(): string|null
	{
		return $this->deviceName;
	}

	public function getLastUsedAt(): ImmutableDateTime|null
	{
		return $this->lastUsedAt;
	}

	public function matches(string $tokenHash): bool
	{
		return hash_equals($this->tokenHash, $tokenHash);
	}

	public function rotate(
		string $tokenHash,
		string $replacementHash,
		ImmutableDateTime $now,
		string $deviceName,
	): bool
	{
		if (!$this->matches($tokenHash)) {
			return false;
		}

		$this->tokenHash = $replacementHash;
		$this->deviceName = $deviceName;
		$this->lastUsedAt = $now;
		return true;
	}

}
