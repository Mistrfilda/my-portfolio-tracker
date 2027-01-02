<?php

declare(strict_types = 1);

namespace App\Test\Unit\Security\TwoFactor;

use App\Security\TwoFactor\TotpService;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use const PHP_URL_QUERY;

class TotpServiceTest extends TestCase
{

	public function testProvisioningForAuthenticatorApps(): void
	{
		$service = new TotpService(self::createStub(ClockInterface::class));
		$secret = $service->generateSecret();
		self::assertMatchesRegularExpression('~^[A-Z2-7]{32}$~', $secret);
		self::assertNotSame($secret, $service->generateSecret());
		$uri = $service->provisioningUri($secret, 'john:doe@example.com');
		self::assertStringStartsWith('otpauth://totp/My Portfolio Tracker:john-doe@example.com?', rawurldecode($uri));
		$query = parse_url($uri, PHP_URL_QUERY);
		self::assertIsString($query);
		parse_str($query, $parameters);
		self::assertSame('My Portfolio Tracker', $parameters['issuer']);
		self::assertSame($secret, $parameters['secret']);
	}

	public function testRfc6238VectorAndWindow(): void
	{
		// RFC 6238, Appendix B, first SHA-1 vector truncated to six digits.
		$secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
		$clock = self::createStub(ClockInterface::class);
		$clock->method('now')->willReturn(
			new DateTimeImmutable('@29'),
			new DateTimeImmutable('@59'),
			new DateTimeImmutable('@60'),
			new DateTimeImmutable('@90'),
		);
		$service = new TotpService($clock);
		self::assertNull($service->verify($secret, '28708'));
		self::assertNull($service->verify($secret, '287082x'));
		self::assertNull($service->verify($secret, '287082'));
		self::assertSame(1, $service->verify($secret, '287082'));
		self::assertSame(1, $service->verify($secret, '287082'));
		self::assertNull($service->verify($secret, '287082'));
	}

}
