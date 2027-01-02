<?php

declare(strict_types = 1);

namespace App\Test\Integration\Security;

use App\Admin\AppAdminFacade;
use App\Admin\CurrentAppAdminGetter;
use App\Login\UI\LoginPresenter;
use App\Login\UI\LoginTemplate;
use App\Security\TwoFactor\TotpClock;
use App\Security\TwoFactor\TrustedDeviceCookie;
use App\Security\TwoFactor\TwoFactorAuthenticationFacade;
use App\Security\TwoFactor\TwoFactorAuthenticationRepository;
use App\Security\TwoFactor\TwoFactorConfig;
use App\Security\TwoFactor\TwoFactorLogin;
use App\Security\TwoFactor\UI\TwoFactorSettingsPresenter;
use App\Security\TwoFactor\UI\TwoFactorSettingsTemplate;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Application\IPresenterFactory;
use Nette\Application\Request;
use Nette\Application\Response;
use Nette\Application\Responses\RedirectResponse;
use Nette\Application\Responses\TextResponse;
use Nette\Http\Helpers;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Nette\Http\Request as HttpRequest;
use Nette\Http\Session;
use Nette\Http\UrlScript;
use Nette\Security\User;
use OTPHP\TOTP;
use PHPUnit\Framework\Attributes\DataProvider;

class TwoFactorLoginTest extends TwoFactorTestCase
{

	private TOTP $totp;

	private string $backup;

	private string $backlink = '';

	private string|null $cookie = null;

	private ImmutableDateTime|null $expiresAt = null;

	public function testPasswordAloneOnlySignsInAnUnpairedAccount(): void
	{
		file_put_contents($this->file, '');
		$html = $this->html($this->request());
		self::assertStringContainsString('Přihlašovací jméno', $html);
		self::assertStringContainsString('for="frm-loginForm-password"', $html);
		self::assertStringContainsString('id="frm-loginForm-password"', $html);
		self::assertStringContainsString('Nesprávná kombinace', $this->html($this->password('wrong')));
		self::assertFalse($this->loggedIn());
		self::assertInstanceOf(RedirectResponse::class, $this->password());
		self::assertTrue($this->loggedIn());
	}

	public function testLoginRequiresAFreshCodeAndPreservesBacklink(): void
	{
		$this->pair();
		$this->backlink = 'test1';
		$requests = $this->getService(Session::class)->getSection('Nette.Application/requests');
		$requests->set(
			$this->backlink,
			[null, new Request('Admin:AppAdminChangePassword', 'GET', ['action' => 'default'])],
		);
		$response = $this->challenge();
		self::assertStringContainsString('backlink=test1', $response->getUrl());
		self::assertNotNull($requests->get($this->backlink));
		self::assertNull($this->getService(User::class)->getIdentity());
		$html = $this->html($this->request());
		self::assertSame(1, substr_count($html, 'name="code"'));
		self::assertSame(1, substr_count($html, 'autocomplete="one-time-code"'));
		self::assertSame(6, substr_count($html, 'slot === '));
		self::assertStringContainsString('data-otp="totp"', $html);
		self::assertStringContainsString('Použít záložní kód', $html);
		self::assertStringContainsString('Zapamatovat toto zařízení na 7 dní', $html);
		self::assertStringNotContainsString('name="password"', $html);
		$this->assertRejected($this->incorrectCode($this->totp->getSecret()));
		$this->assertRejected($this->totp->now());
		$this->now = $this->now->modify('+30 seconds');
		self::assertInstanceOf(RedirectResponse::class, $this->verify($this->totp->now()));
		self::assertTrue($this->loggedIn());
		self::assertSame($this->account->getIdToString(), $this->getService(User::class)->getId());
		self::assertFalse($this->getService(TwoFactorLogin::class)->isPending());
		self::assertNull($requests->get($this->backlink));

		$this->logout();
		$this->challenge();
		$this->assertRejected($this->totp->now());
	}

	public function testExpiredOrCancelledChallengeDoesNotAcceptACode(): void
	{
		$this->pair();
		$this->challenge();
		$this->now = $this->now->modify('+5 minutes');
		$this->assertExpired();
		$this->challenge();
		self::assertInstanceOf(RedirectResponse::class, $this->request('cancelForm'));
		$this->assertExpired();
		$this->challenge();
		$this->sessionId = 'different';
		$this->assertExpired();
	}

	public function testChangingPasswordInvalidatesAnOutstandingChallenge(): void
	{
		$this->pair();
		$this->challenge();
		$this->now = $this->now->modify('+30 seconds');
		$this->changePassword();
		$this->assertExpired();
	}

	public function testAttemptLimitSurvivesRestartingTheLoginProcess(): void
	{
		$this->pair();
		$this->challenge();
		$this->now = $this->now->modify('+30 seconds');
		$invalid = $this->incorrectCode($this->totp->getSecret());
		for ($i = 0; $i < 5; $i++) {
			$this->assertRejected($invalid);
		}

		$this->challenge();
		self::assertStringContainsString('Příliš mnoho pokusů', $this->html($this->verify($this->totp->now())));
		self::assertFalse($this->loggedIn());
		$this->now = $this->now->modify('+5 minutes');
		$this->challenge();
		self::assertInstanceOf(RedirectResponse::class, $this->verify($this->totp->now()));
		self::assertTrue($this->loggedIn());
	}

	public function testDisabledFeatureIgnoresExistingEnrolmentAndNeedsNoKey(): void
	{
		$this->pair();
		$this->replaceService(TwoFactorConfig::class, new TwoFactorConfig(false, 5, 5, 5, 10, 7));
		file_put_contents($this->file, '');
		self::assertInstanceOf(RedirectResponse::class, $this->password());
		self::assertTrue($this->loggedIn());
	}

	public function testZeroDaysDisablesTrustEvenWhenTheCheckboxIsSubmitted(): void
	{
		$this->replaceService(TwoFactorConfig::class, new TwoFactorConfig(true, 5, 5, 5, 10, 0));
		$this->configureBrowser(false);
		$this->pair();
		$this->challenge();
		self::assertStringNotContainsString('name="remember"', $this->html($this->request()));
		$this->now = $this->now->modify('+30 seconds');
		self::assertInstanceOf(RedirectResponse::class, $this->verify($this->totp->now(), true));
		self::assertTrue($this->loggedIn());
		self::assertNull($this->cookie);
		$this->logout();
		$this->challenge();
	}

	public function testChangingPasswordInvalidatesAnExistingTrustedDevice(): void
	{
		$this->configureBrowser(true);
		$this->pair();
		$this->challenge();
		$this->now = $this->now->modify('+30 seconds');
		self::assertInstanceOf(RedirectResponse::class, $this->verify($this->totp->now(), true));
		self::assertNotNull($this->cookie);
		$this->changePassword();
		self::assertSame([], $this->settings()->trustedDevices);
		$this->logout();
		self::assertInstanceOf(RedirectResponse::class, $this->password('new-password'));
		self::assertFalse($this->loggedIn());
		self::assertTrue($this->getService(TwoFactorLogin::class)->isPending());
	}

	public function testRememberedBrowsersAreListedAndCanBeForgottenIndividually(): void
	{
		$this->configureBrowser(false);
		$this->pair();
		$this->challenge();
		$this->now = $this->now->modify('+30 seconds');
		self::assertInstanceOf(RedirectResponse::class, $this->verify($this->totp->now(), true));
		$first = $this->cookie;
		self::assertNotNull($first);
		$this->switchBrowser();
		$this->challenge();
		$this->now = $this->now->modify('+30 seconds');
		self::assertInstanceOf(RedirectResponse::class, $this->verify($this->totp->now(), true));
		$current = $this->cookie;
		self::assertNotNull($current);
		$page = $this->settings();
		self::assertCount(2, $page->trustedDevices);
		[$here, $other] = $page->trustedDevices;
		self::assertTrue($here->current);
		self::assertFalse($other->current);
		self::assertSame('Chrome · macOS', $here->name);
		self::assertSame($this->now->getTimestamp(), $here->lastUsedAt?->getTimestamp());
		$html = $page->renderToString();
		self::assertSame(1, substr_count($html, 'Tento prohlížeč'));
		self::assertSame(2, substr_count($html, 'name="deviceId"'));
		self::assertTrue(str_contains($html, 'value="' . $other->id . '"'));
		self::assertFalse(str_contains($html, $current) || str_contains($html, $first));

		$this->forgetDevice($other->id);
		self::assertTrue($current === $this->cookie);
		$this->getService(EntityManagerInterface::class)->clear();
		$remaining = $this->settings()->trustedDevices;
		self::assertCount(1, $remaining);
		self::assertSame($here->id, $remaining[0]->id);
		$this->forgetDevice($here->id);
		self::assertNull($this->cookie);
		self::assertTrue($this->loggedIn());
		self::assertTrue(str_contains($this->settings()->renderToString(), 'Zatím nemáte žádné zapamatované zařízení'));
		$this->logout();
		$this->cookie = $first;
		$this->challenge();
		$this->cookie = $current;
		$this->challenge();
	}

	/** @return array<string, array{bool}> */
	public static function protocols(): array
	{
		return ['HTTP' => [false], 'HTTPS' => [true]];
	}

	#[DataProvider('protocols')]
	public function testTrustRotatesOnlyAfterPasswordAndKeepsOriginalExpiry(bool $secure): void
	{
		$this->configureBrowser($secure);
		$this->pair();
		$this->challenge();
		$html = $this->html($this->request());
		self::assertSame(!$secure, str_contains($html, 'Přes HTTP'));
		$this->now = $this->now->modify('+30 seconds');
		self::assertInstanceOf(RedirectResponse::class, $this->verify($this->totp->now(), true));
		self::assertTrue($this->loggedIn());
		$first = $this->cookie;
		self::assertNotNull($first);
		$stored = $this->getService(Connection::class)->fetchOne(
			'SELECT d.token_hash FROM two_factor_trusted_device d
			JOIN two_factor_authentication a ON a.id = d.two_factor_authentication_id WHERE a.app_admin_id = ?',
			[$this->account->getIdToString()],
		);
		self::assertIsString($stored);
		self::assertFalse(hash_equals($first, $stored));
		self::assertSame($this->now->modify('+7 days')->getTimestamp(), $this->expiresAt?->getTimestamp());
		$this->assertCannotTransferDevice($first, $secure);
		// Devices issued before the list was introduced have no display metadata.
		$id = $this->settings()->trustedDevices[0]->id;
		$this->getService(Connection::class)->update(
			'two_factor_trusted_device',
			['device_name' => null, 'last_used_at' => null],
			['id' => $id],
		);
		$this->getService(EntityManagerInterface::class)->clear();
		$legacy = $this->settings()->trustedDevices[0];
		self::assertTrue($legacy->current);
		self::assertSame('Chrome · macOS', $legacy->name);
		self::assertNull($legacy->lastUsedAt);
		$this->logout();
		$this->now = $this->now->modify('+1 day');
		self::assertInstanceOf(TextResponse::class, $this->password('wrong'));
		self::assertFalse($this->loggedIn());
		self::assertTrue($first === $this->cookie);

		self::assertInstanceOf(RedirectResponse::class, $this->password());
		self::assertTrue($this->loggedIn());
		$replacement = $this->cookie;
		self::assertTrue($replacement !== $first);
		self::assertSame($this->now->modify('+6 days')->getTimestamp(), $this->expiresAt?->getTimestamp());
		$updated = $this->settings()->trustedDevices[0];
		self::assertSame($id, $updated->id);
		self::assertSame($this->now->getTimestamp(), $updated->lastUsedAt?->getTimestamp());
		self::assertSame($this->expiresAt->getTimestamp(), $updated->expiresAt->getTimestamp());
		$this->logout();
		$this->cookie = $first;
		$this->challenge();
		$this->cookie = $replacement;
		$this->now = $this->now->modify('+6 days');
		$this->challenge();
	}

	public function testBackupIsSingleUseAndRevokesTrustEvenWhenRememberIsRequested(): void
	{
		$this->configureBrowser(true);
		$this->pair();
		$this->challenge();
		$this->now = $this->now->modify('+30 seconds');
		self::assertInstanceOf(RedirectResponse::class, $this->verify($this->totp->now(), true));
		$first = $this->cookie;
		self::assertNotNull($first);
		$this->switchBrowser();
		$this->challenge();
		file_put_contents($this->file, '');
		self::assertInstanceOf(RedirectResponse::class, $this->verify($this->backup, true));
		self::assertTrue($this->loggedIn());
		self::assertNull($this->cookie);
		$this->logout();
		$this->cookie = $first;
		$this->challenge();
		$this->assertRejected($this->backup);
	}

	private function assertCannotTransferDevice(string $token, bool $issuedOverHttps): void
	{
		$authentication = $this->getService(TwoFactorAuthenticationRepository::class)->findForAccount($this->account);
		self::assertNotNull($authentication);
		$otherProtocol = new HttpRequest(
			new UrlScript($issuedOverHttps ? 'http://tracker.test/' : 'https://tracker.test/'),
			cookies: [($issuedOverHttps ? TrustedDeviceCookie::HTTP_NAME : TrustedDeviceCookie::HTTPS_NAME) => $token],
		);
		$devices = new TrustedDeviceCookie(
			$otherProtocol,
			self::createStub(IResponse::class),
			$this->getService(TwoFactorConfig::class),
			$this->getDatetimeFactory(),
		);
		self::assertFalse($devices->verifyAndRotate($this->account, $authentication));
	}

	private function configureBrowser(bool $secure): void
	{
		// Plain HTTP on a LAN may omit Sec-Fetch-Site, so exercise Nette's SameSite fallback.
		$http = new HttpRequest(
			new UrlScript($secure ? 'https://tracker.test/' : 'http://tracker.test/'),
			cookies: $secure ? [] : [Helpers::StrictCookieName => '1'],
			headers: $secure ? ['Sec-Fetch-Site' => 'same-origin'] : [],
		);
		$this->replaceService(IRequest::class, $http);
		$request = self::createStub(IRequest::class);
		$request->method('isSecured')->willReturn($http->isSecured());
		$request->method('getHeader')->willReturn('Mozilla/5.0 (Macintosh) Chrome/124.0 Safari/537.36');
		$request->method('getCookie')->willReturnCallback(function (string $name) use ($secure): string|null {
			self::assertSame($secure ? TrustedDeviceCookie::HTTPS_NAME : TrustedDeviceCookie::HTTP_NAME, $name);
			return $this->cookie;
		});
		$response = self::createStub(IResponse::class);
		$response->method('deleteCookie')->willReturnCallback(function (
			string $name,
			string $path,
			string|null $domain,
			bool $secureFlag,
		) use ($secure): void {
			self::assertSame($secure ? TrustedDeviceCookie::HTTPS_NAME : TrustedDeviceCookie::HTTP_NAME, $name);
			self::assertSame('/', $path);
			self::assertNull($domain);
			self::assertSame($secure, $secureFlag);
			$this->cookie = null;
		});
		$response->method('setCookie')->willReturnCallback(function (
			string $name,
			string $value,
			ImmutableDateTime $expiresAt,
			string $path,
			string|null $domain,
			bool $secureFlag,
			bool $httpOnly,
		) use ($secure): void {
			self::assertSame($secure ? TrustedDeviceCookie::HTTPS_NAME : TrustedDeviceCookie::HTTP_NAME, $name);
			self::assertSame('/', $path);
			self::assertNull($domain);
			self::assertSame($secure, $secureFlag);
			self::assertTrue($httpOnly);
			$this->cookie = $value;
			$this->expiresAt = $expiresAt;
		});
		$this->replaceService(TrustedDeviceCookie::class, new TrustedDeviceCookie(
			$request,
			$response,
			$this->getService(TwoFactorConfig::class),
			$this->getDatetimeFactory(),
		));
	}

	private function pair(): void
	{
		$facade = $this->getService(TwoFactorAuthenticationFacade::class);
		self::assertTrue($facade->beginSetup($this->account, 'test-password'));
		$secret = $facade->pendingSecret($this->account);
		self::assertNotEmpty($secret);
		$this->totp = TOTP::createFromSecret($secret, new TotpClock($this->getDatetimeFactory()));
		$codes = $facade->confirmSetup($this->account, $this->totp->now());
		self::assertNotNull($codes);
		$this->backup = $codes[0];
	}

	private function changePassword(): void
	{
		$this->getService(AppAdminFacade::class)->changeAppAdminPassword($this->account->getId(), 'new-password');
	}

	private function settings(): TwoFactorSettingsTemplate
	{
		$response = $this->request(settings: true);
		self::assertInstanceOf(TextResponse::class, $response);
		$template = $response->getSource();
		self::assertInstanceOf(TwoFactorSettingsTemplate::class, $template);
		return $template;
	}

	private function forgetDevice(string $id): void
	{
		$response = $this->request('forgetDeviceForm', ['deviceId' => $id], settings: true);
		self::assertInstanceOf(RedirectResponse::class, $response);
	}

	private function assertExpired(): void
	{
		self::assertStringContainsString('Ověření už není platné', $this->html($this->verify($this->totp->now())));
		self::assertFalse($this->loggedIn());
	}

	private function assertRejected(string $code): void
	{
		$html = $this->html($this->verify($code));
		self::assertStringContainsString('Kód není platný', $html);
		self::assertFalse(str_contains($html, $code));
		self::assertTrue(str_contains($html, strlen($code) === 6 ? 'data-otp="totp"' : 'data-otp="recovery"'));
		self::assertFalse($this->loggedIn());
	}

	private function loggedIn(): bool
	{
		return $this->getService(CurrentAppAdminGetter::class)->isLoggedIn();
	}

	private function logout(): void
	{
		$this->getService(CurrentAppAdminGetter::class)->logout();
		$this->getService(EntityManagerInterface::class)->clear();
	}

	private function switchBrowser(): void
	{
		$this->logout();
		$this->sessionId = 'other-browser';
		$this->cookie = null;
		$this->expiresAt = null;
	}

	private function challenge(): RedirectResponse
	{
		$response = $this->password();
		self::assertInstanceOf(RedirectResponse::class, $response);
		self::assertFalse($this->loggedIn());
		self::assertTrue($this->getService(TwoFactorLogin::class)->isPending());
		return $response;
	}

	private function password(string $password = 'test-password'): Response
	{
		return $this->request('loginForm', ['username' => $this->account->getUsername(), 'password' => $password]);
	}

	private function verify(string $code, bool $remember = false): Response
	{
		$data = ['code' => $code];
		if ($remember) {
			$data['remember'] = '1';
		}

		return $this->request('verificationForm', $data);
	}

	private function html(Response $response): string
	{
		self::assertInstanceOf(TextResponse::class, $response);
		$template = $response->getSource();
		self::assertInstanceOf(LoginTemplate::class, $template);
		return $template->renderToString();
	}

	/** @param array<string, string> $data */
	private function request(string|null $form = null, array $data = [], bool $settings = false): Response
	{
		$name = $settings ? 'Admin:TwoFactorSettings' : 'Admin:Login';
		$presenter = $this->getService(IPresenterFactory::class)->createPresenter($name);
		self::assertInstanceOf($settings ? TwoFactorSettingsPresenter::class : LoginPresenter::class, $presenter);
		$presenter->autoCanonicalize = false;
		if ($form !== null) {
			$data['_do'] = $form . '-submit';
		}

		return $presenter->run(new Request(
			$name,
			$form === null ? 'GET' : 'POST',
			['action' => 'default', 'backlink' => $this->backlink],
			$data,
		));
	}

}
