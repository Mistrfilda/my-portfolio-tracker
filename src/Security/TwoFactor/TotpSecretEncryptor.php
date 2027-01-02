<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor;

use SensitiveParameter;
use const SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_ABYTES;
use const SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES;
use const SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;

final readonly class TotpSecretEncryptor
{

	private const int NONCE_LENGTH = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;

	public function __construct(private string $keyFile)
	{
	}

	public function encrypt(#[SensitiveParameter] string $secret, string $accountId): string
	{
		$nonce = random_bytes(self::NONCE_LENGTH);
		$ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
			$secret,
			$accountId,
			$nonce,
			$this->loadKey(),
		);

		return base64_encode($nonce . $ciphertext);
	}

	public function decrypt(string $encryptedSecret, string $accountId): string
	{
		$data = base64_decode($encryptedSecret, true);
		if ($data === false || strlen($data) <= self::NONCE_LENGTH + SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_ABYTES) {
			throw new TotpKeyException('Invalid encrypted TOTP secret.');
		}

		$secret = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
			substr($data, self::NONCE_LENGTH),
			$accountId,
			substr($data, 0, self::NONCE_LENGTH),
			$this->loadKey(),
		);
		if ($secret === false) {
			throw new TotpKeyException('Cannot authenticate the TOTP secret.');
		}

		return $secret;
	}

	private function loadKey(): string
	{
		$key = is_file($this->keyFile) && is_readable($this->keyFile) ? file_get_contents($this->keyFile) : false;
		if ($key === false || strlen($key) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES) {
			throw new TotpKeyException('Missing or invalid TOTP encryption key.');
		}

		return $key;
	}

}
