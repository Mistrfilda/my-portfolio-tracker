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
