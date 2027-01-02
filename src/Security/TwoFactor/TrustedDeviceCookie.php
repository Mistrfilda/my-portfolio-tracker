<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor;

use App\Admin\AppAdmin;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use SensitiveParameter;

final readonly class TrustedDeviceCookie
{

	public const string HTTPS_NAME = '__Host-portfolio-trusted-device';

	public const string HTTP_NAME = 'portfolio-trusted-device';

	public function __construct(
		private IRequest $request,
		private IResponse $response,
		private TwoFactorConfig $config,
		private DatetimeFactory $datetimeFactory,
	)
	{
	}

	public function isAvailable(): bool
	{
		return $this->config->enabled && $this->config->trustedDeviceDays > 0;
	}

	public function remember(AppAdmin $account, TwoFactorAuthentication $authentication): void
	{
		if (!$this->isAvailable()) {
			return;
		}

		$now = $this->datetimeFactory->createNow();
		$expiresAt = $now->modify('+' . $this->config->trustedDeviceDays . ' days');
		$token = bin2hex(random_bytes(32));
		$authentication->rememberDevice($this->fingerprint($account, $token), $now, $expiresAt, $this->deviceName());
		$this->send($token, $expiresAt);
	}

	public function verifyAndRotate(AppAdmin $account, TwoFactorAuthentication $authentication): bool
	{
		if (!$this->isAvailable()) {
			return false;
		}

		$fingerprint = $this->currentFingerprint($account);
		if ($fingerprint === null) {
			return false;
		}

		$replacement = bin2hex(random_bytes(32));
		$expiresAt = $authentication->rotateDevice(
			$fingerprint,
			$this->fingerprint($account, $replacement),
			$this->datetimeFactory->createNow(),
			$this->deviceName(),
		);
		if ($expiresAt === null) {
			return false;
		}

		// Rotate on each login without extending the original trust period.
		$this->send($replacement, $expiresAt);
		return true;
	}

	public function isCurrent(AppAdmin $account, TrustedDevice $device): bool
	{
		$fingerprint = $this->currentFingerprint($account);
		return $fingerprint !== null && $device->matches($fingerprint);
	}

	public function forgetIfCurrent(AppAdmin $account, TrustedDevice $device): void
	{
		if ($this->isCurrent($account, $device)) {
			$this->response->deleteCookie($this->name(), path: '/', secure: $this->request->isSecured());
		}
	}

	public function deviceName(): string
	{
		// A display hint only. Never store the raw header or rely on it for authentication.
		$agent = $this->request->getHeader('User-Agent') ?? '';
		$browser = match (true) {
			str_contains($agent, 'Edg/') || str_contains($agent, 'EdgiOS/') || str_contains($agent, 'EdgA/') => 'Edge',
			str_contains($agent, 'OPR/') => 'Opera',
			str_contains($agent, 'SamsungBrowser/') => 'Samsung Internet',
			str_contains($agent, 'Firefox/') || str_contains($agent, 'FxiOS/') => 'Firefox',
			str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS/') => 'Chrome',
			str_contains($agent, 'Safari/') => 'Safari',
			default => 'Neznámý prohlížeč',
		};
		$system = match (true) {
			str_contains($agent, 'iPhone') => 'iPhone',
			str_contains($agent, 'iPad') => 'iPad',
			str_contains($agent, 'Android') => 'Android',
			str_contains($agent, 'Windows') => 'Windows',
			str_contains($agent, 'Macintosh') => 'macOS',
			str_contains($agent, 'CrOS') => 'ChromeOS',
			str_contains($agent, 'Linux') => 'Linux',
			default => null,
		};
		return $system === null ? $browser : $browser . ' · ' . $system;
	}

	private function currentFingerprint(AppAdmin $account): string|null
	{
		$token = $this->request->getCookie($this->name());
		return is_string($token) && preg_match('~^[0-9a-f]{64}$~D', $token) === 1
			? $this->fingerprint($account, $token)
			: null;
	}

	private function fingerprint(AppAdmin $account, #[SensitiveParameter] string $token): string
	{
		// A password change invalidates every token issued under the old password hash.
		return hash_hmac('sha256', $this->name() . ':' . $token, $account->getPassword());
	}

	private function name(): string
	{
		return $this->request->isSecured() ? self::HTTPS_NAME : self::HTTP_NAME;
	}

	private function send(#[SensitiveParameter] string $token, ImmutableDateTime $expiresAt): void
	{
		$this->response->setCookie(
			$this->name(),
			$token,
			$expiresAt,
			path: '/',
			secure: $this->request->isSecured(),
			httpOnly: true,
		);
	}

}
