<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor;

use App\Admin\AppAdmin;
use App\Doctrine\Entity;
use App\Doctrine\Uuid;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Security\Passwords;
use SensitiveParameter;

#[ORM\Entity]
#[ORM\Table('two_factor_authentication')]
class TwoFactorAuthentication implements Entity
{

	use Uuid;

	#[ORM\OneToOne(targetEntity: AppAdmin::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private AppAdmin $appAdmin;

	#[ORM\Column(type: Types::STRING)]
	private string $encryptedSecret;

	#[ORM\Column(type: 'datetime_immutable')]
	private ImmutableDateTime $enabledAt;

	#[ORM\Column(type: Types::INTEGER)]
	private int $lastUsedTimeStep;

	/** @var Collection<int, RecoveryCode> */
	#[ORM\OneToMany(
		targetEntity: RecoveryCode::class,
		mappedBy: 'authentication',
		cascade: ['persist'],
		orphanRemoval: true,
	)]
	private Collection $recoveryCodes;

	/** @var Collection<int, TrustedDevice> */
	#[ORM\OneToMany(
		targetEntity: TrustedDevice::class,
		mappedBy: 'authentication',
		cascade: ['persist'],
		orphanRemoval: true,
	)]
	private Collection $trustedDevices;

	public function __construct(
		AppAdmin $appAdmin,
		string $encryptedSecret,
		ImmutableDateTime $enabledAt,
		int $lastUsedTimeStep,
	)
	{
		$this->appAdmin = $appAdmin;
		$this->encryptedSecret = $encryptedSecret;
		$this->enabledAt = $enabledAt;
		$this->lastUsedTimeStep = $lastUsedTimeStep;
		$this->recoveryCodes = new ArrayCollection();
		$this->trustedDevices = new ArrayCollection();
	}

	public function getEncryptedSecret(): string
	{
		return $this->encryptedSecret;
	}

	public function getEnabledAt(): ImmutableDateTime
	{
		return $this->enabledAt;
	}

	public function acceptTimeStep(int $timeStep): bool
	{
		if ($timeStep <= $this->lastUsedTimeStep) {
			return false;
		}

		$this->lastUsedTimeStep = $timeStep;
		return true;
	}

	/** @return list<string> */
	public function replaceRecoveryCodes(int $count, Passwords $passwords, ImmutableDateTime $now): array
	{
		$this->recoveryCodes->clear();
		$this->forgetAllDevices();
		$codes = [];
		for ($i = 0; $i < $count; $i++) {
			$code = implode('-', str_split(strtoupper(bin2hex(random_bytes(10))), 4));
			$this->recoveryCodes->add(new RecoveryCode($this, $passwords->hash($code), $now));
			$codes[] = $code;
		}

		return $codes;
	}

	public function consumeRecoveryCode(
		#[SensitiveParameter] string $code,
		Passwords $passwords,
		ImmutableDateTime $now,
	): bool
	{
		if (preg_match('~^[0-9a-f]{4}(?:-[0-9a-f]{4}){4}$~iD', $code) !== 1) {
			return false;
		}

		foreach ($this->recoveryCodes as $recoveryCode) {
			if ($recoveryCode->consume(strtoupper($code), $passwords, $now)) {
				$this->forgetAllDevices();
				return true;
			}
		}

		return false;
	}

	/** @return list<TrustedDevice> */
	public function activeDevices(ImmutableDateTime $now): array
	{
		return $this->trustedDevices->filter(
			static fn (TrustedDevice $device): bool => $device->getExpiresAt() > $now,
		)->getValues();
	}

	public function forgetDevice(string $deviceId): TrustedDevice|null
	{
		foreach ($this->trustedDevices as $device) {
			if ($device->getIdToString() === $deviceId) {
				$this->trustedDevices->removeElement($device);
				return $device;
			}
		}

		return null;
	}

	public function forgetAllDevices(): void
	{
		$this->trustedDevices->clear();
	}

	public function rememberDevice(
		string $tokenHash,
		ImmutableDateTime $now,
		ImmutableDateTime $expiresAt,
		string $deviceName,
	): void
	{
		$this->removeExpiredDevices($now);
		$this->trustedDevices->add(new TrustedDevice($this, $tokenHash, $expiresAt, $deviceName, $now));
	}

	public function rotateDevice(
		string $tokenHash,
		string $replacementHash,
		ImmutableDateTime $now,
		string $deviceName,
	): ImmutableDateTime|null
	{
		$this->removeExpiredDevices($now);
		foreach ($this->trustedDevices as $device) {
			if ($device->rotate($tokenHash, $replacementHash, $now, $deviceName)) {
				return $device->getExpiresAt();
			}
		}

		return null;
	}

	private function removeExpiredDevices(ImmutableDateTime $now): void
	{
		foreach ($this->trustedDevices as $device) {
			if ($device->getExpiresAt() <= $now) {
				$this->trustedDevices->removeElement($device);
			}
		}
	}

}
