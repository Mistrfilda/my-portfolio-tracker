<?php

declare(strict_types = 1);

namespace App\Test\Unit\Security\TwoFactor;

use App\Admin\AppAdmin;
use App\Security\TwoFactor\TwoFactorAuthentication;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Security\Passwords;
use PHPUnit\Framework\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{

	public function testDevicesRotateIndependentlyAndExpireOrAreForgottenOnRecoveryCodeReplacement(): void
	{
		$now = new ImmutableDateTime();
		$authentication = new TwoFactorAuthentication(self::createStub(AppAdmin::class), 'encrypted', $now, 51);
		$tomorrow = $now->modify('+1 day');
		$nextWeek = $now->modify('+7 days');
		$authentication->rememberDevice('first', $now, $tomorrow, 'Firefox');
		$authentication->rememberDevice('second', $now, $nextWeek, 'Safari');
		self::assertCount(2, $authentication->activeDevices($now));
		self::assertCount(1, $authentication->activeDevices($tomorrow));
		self::assertSame($tomorrow, $authentication->rotateDevice('first', 'rotated', $now, 'Firefox'));
		self::assertNull($authentication->rotateDevice('first', 'replay', $now, 'Firefox'));
		self::assertNull($authentication->rotateDevice('rotated', 'expired', $tomorrow, 'Firefox'));
		self::assertSame($nextWeek, $authentication->rotateDevice('second', 'new', $tomorrow, 'Safari'));
		$devices = $authentication->activeDevices($tomorrow);
		self::assertSame('Safari', $devices[0]->getDeviceName());
		self::assertSame($tomorrow, $devices[0]->getLastUsedAt());
		self::assertSame([], $authentication->activeDevices($nextWeek));
		$authentication->replaceRecoveryCodes(1, Passwords::bcrypt(4), $tomorrow);
		self::assertNull($authentication->rotateDevice('new', 'forgotten', $tomorrow, 'Safari'));
	}

	public function testOneTimeCredentialsAndReplacement(): void
	{
		$now = new ImmutableDateTime();
		$authentication = new TwoFactorAuthentication(self::createStub(AppAdmin::class), 'encrypted', $now, 51);
		self::assertFalse($authentication->acceptTimeStep(50));
		self::assertFalse($authentication->acceptTimeStep(51));
		self::assertTrue($authentication->acceptTimeStep(52));
		self::assertFalse($authentication->acceptTimeStep(52));

		$passwords = Passwords::bcrypt(4);
		$codes = $authentication->replaceRecoveryCodes(10, $passwords, $now);
		self::assertCount(10, array_unique($codes));
		self::assertTrue($authentication->consumeRecoveryCode(strtolower($codes[0]), $passwords, $now));
		self::assertFalse($authentication->consumeRecoveryCode($codes[0], $passwords, $now));
		$newCodes = $authentication->replaceRecoveryCodes(2, $passwords, $now);
		self::assertFalse($authentication->consumeRecoveryCode($codes[1], $passwords, $now));
		self::assertTrue($authentication->consumeRecoveryCode($newCodes[0], $passwords, $now));
	}

}
