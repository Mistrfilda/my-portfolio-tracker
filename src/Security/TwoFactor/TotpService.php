<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor;

use InvalidArgumentException;
use OTPHP\TOTP;
use Psr\Clock\ClockInterface;
use SensitiveParameter;

final readonly class TotpService
{

	public function __construct(private ClockInterface $clock)
	{
	}

	public function generateSecret(): string
	{
		return TOTP::generate($this->clock, 20)->getSecret();
	}

	public function provisioningUri(#[SensitiveParameter] string $secret, string $username): string
	{
		$label = str_ireplace([':', '%3a'], '-', $username);
		return $this->create($secret)
			->withIssuer('My Portfolio Tracker')
			->withLabel($label !== '' ? $label : 'Tracker')
			->getProvisioningUri();
	}

	public function verify(
		#[SensitiveParameter] string $secret,
		#[SensitiveParameter] string $code,
	): int|null
	{
		if (preg_match('~^[0-9]{6}$~D', $code) !== 1) {
			return null;
		}

		$totp = $this->create($secret);
		$now = max(0, $this->clock->now()->getTimestamp());
		// Accept one previous period for delivery delay. Record the period that actually matched.
		foreach ([$now, $now - $totp->getPeriod()] as $timestamp) {
			if ($timestamp >= 0 && $totp->verify($code, $timestamp)) {
				return intdiv($timestamp, $totp->getPeriod());
			}
		}

		return null;
	}

	private function create(#[SensitiveParameter] string $secret): TOTP
	{
		if ($secret === '') {
			throw new InvalidArgumentException('TOTP secret cannot be empty.');
		}

		return TOTP::createFromSecret($secret, $this->clock);
	}

}
