<?php

declare(strict_types = 1);

namespace App\Test\Unit\Security\TwoFactor;

use App\Security\TwoFactor\TotpKeyException;
use App\Security\TwoFactor\TotpSecretEncryptor;
use PHPUnit\Framework\TestCase;

class TotpSecretEncryptorTest extends TestCase
{

	private string $file;

	protected function setUp(): void
	{
		$file = tempnam(sys_get_temp_dir(), 'totp-test-');
		self::assertIsString($file);
		$this->file = $file;
	}

	protected function tearDown(): void
	{
		unlink($this->file);
	}

	public function testEncryptionBindsSecretToAccountAndUsesFreshNonces(): void
	{
		file_put_contents($this->file, random_bytes(32));
		$encryptor = new TotpSecretEncryptor($this->file);
		$secret = random_bytes(20);
		$encrypted = $encryptor->encrypt($secret, 'user1');
		self::assertNotSame($encrypted, $encryptor->encrypt($secret, 'user1'));
		self::assertSame($secret, $encryptor->decrypt($encrypted, 'user1'));
		$this->expectException(TotpKeyException::class);
		$encryptor->decrypt($encrypted, 'user2');
	}

	public function testInvalidKeyDoesNotFallBackToPlaintext(): void
	{
		$encryptor = new TotpSecretEncryptor($this->file);
		$this->expectException(TotpKeyException::class);
		$encryptor->encrypt('test', 'user');
	}

	public function testReplacedKeyDoesNotSilentlyResetEnrolment(): void
	{
		file_put_contents($this->file, random_bytes(32));
		$encryptor = new TotpSecretEncryptor($this->file);
		$encrypted = $encryptor->encrypt('test', 'user');
		file_put_contents($this->file, random_bytes(32));
		$this->expectException(TotpKeyException::class);
		$encryptor->decrypt($encrypted, 'user');
	}

}
