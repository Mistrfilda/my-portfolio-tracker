<?php

declare(strict_types = 1);

namespace App\Test\Integration\Security;

use App\Admin\AppAdminRepository;
use App\Admin\CurrentAppAdminGetter;
use App\OAuth2\Token\OAuthTokenStore;
use App\OAuth2\Token\OAuthTokenType;
use App\Security\TwoFactor\TotpClock;
use App\Security\TwoFactor\TwoFactorAuthentication;
use App\Security\TwoFactor\TwoFactorAuthenticationFacade;
use App\Security\TwoFactor\TwoFactorAuthenticationRepository;
use App\Security\TwoFactor\TwoFactorConfig;
use App\Security\TwoFactor\TwoFactorSetupSession;
use App\Security\TwoFactor\UI\TwoFactorSettingsPresenter;
use App\Security\TwoFactor\UI\TwoFactorSettingsTemplate;
use App\UI\Base\BasePresenterParameters;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Nette\Application\BadRequestException;
use Nette\Application\IPresenterFactory;
use Nette\Application\Request;
use Nette\Application\Response;
use Nette\Application\Responses\RedirectResponse;
use Nette\Application\Responses\TextResponse;
use Nette\Bridges\SecurityHttp\SessionStorage;
use Nette\Security\SimpleIdentity;
use Nette\Security\User;
use OTPHP\TOTP;

class TwoFactorSettingsTest extends TwoFactorTestCase
{

	protected function setUp(): void
	{
		parent::setUp();
		$this->getService(CurrentAppAdminGetter::class)->setApiAppAdmin($this->account);
	}

	public function testOnlySuccessfulPairingKeepsTheCurrentBrowserAndRevokesTheAccountsGrants(): void
	{
		$this->getService(CurrentAppAdminGetter::class)->endApiRequest();
		$user = $this->getService(User::class);
		$storage = $user->getStorage();
		self::assertInstanceOf(SessionStorage::class, $storage);
		$storage->setNamespace($this->getService(BasePresenterParameters::class)->getStorageName());
		$user->login($this->account->getUsername(), 'test-password');
		$otherSession = $user->getIdentity();
		self::assertNotNull($otherSession);
		$owner = $this->account->getIdToString();
		$other = $this->createAccount()->getIdToString();
		$tokens = $this->getService(OAuthTokenStore::class);
		$grants = [];
		foreach ([$owner, $other, null] as $userId) {
			foreach (OAuthTokenType::cases() as $type) {
				if ($userId === null && $type !== OAuthTokenType::ACCESS) {
					continue;
				}

				$id = bin2hex(random_bytes(40));
				$tokens->persist($id, $type, 'test', $userId, ['api:read'], $this->now->modify('+10 minutes'));
				$grants[] = [$id, $type, $userId];
			}
		}

		$this->submitAndRedirect('beginForm', ['password' => 'test-password']);
		$secret = $this->page()->totpSecret;
		self::assertNotEmpty($secret);
		$this->page('confirmForm', ['code' => $this->incorrectCode($secret)]);
		$user->refreshStorage();
		self::assertTrue($user->isLoggedIn());
		foreach ($grants as [$id, $type]) {
			self::assertFalse($tokens->find($id, $type)?->isRevoked());
		}

		$totp = TOTP::createFromSecret($secret, new TotpClock($this->getDatetimeFactory()));
		$confirmed = $this->page('confirmForm', ['code' => $totp->now()]);
		self::assertCount(10, $confirmed->recoveryCodes);
		$user->refreshStorage();
		self::assertTrue($user->isLoggedIn());
		self::assertSame($owner, $user->getId());
		foreach ($grants as [$id, $type, $userId]) {
			self::assertSame($userId === $owner, $tokens->find($id, $type)?->isRevoked());
		}

		foreach ([$otherSession, new SimpleIdentity($owner), new SimpleIdentity($other)] as $identity) {
			$storage->saveAuthentication($identity);
			$user->refreshStorage();
			self::assertSame($identity->getId() === $other, $user->isLoggedIn());
		}
	}

	public function testDevicesAreScopedToTheSignedInAccount(): void
	{
		$other = new TwoFactorAuthentication($this->createAccount(), 'encrypted', $this->now, 0);
		$other->rememberDevice(bin2hex(random_bytes(32)), $this->now, $this->now->modify('+1 day'), 'Firefox');
		$mine = new TwoFactorAuthentication($this->account, 'encrypted', $this->now, 0);
		$mine->rememberDevice(bin2hex(random_bytes(32)), $this->now, $this->now->modify('+1 day'), 'Safari');
		$em = $this->getService(EntityManagerInterface::class);
		$em->persist($mine);
		$em->persist($other);
		$em->flush();
		$otherId = $other->activeDevices($this->now)[0]->getIdToString();
		$page = $this->page();
		self::assertCount(1, $page->trustedDevices);
		self::assertSame('Safari', $page->trustedDevices[0]->name);
		self::assertFalse(str_contains($page->renderToString(), $otherId));
		$this->submitAndRedirect('forgetDeviceForm', ['deviceId' => $otherId]);
		$this->reloadAccount();
		self::assertCount(1, $this->page()->trustedDevices);
		$other = $em->find(TwoFactorAuthentication::class, $other->getId());
		self::assertNotNull($other);
		self::assertCount(1, $other->activeDevices($this->now));
		$this->now = $this->now->modify('+1 day');
		self::assertSame([], $this->page()->trustedDevices);
	}

	public function testPairAndManageThroughTheAuthenticatedForms(): void
	{
		$start = $this->page();
		self::assertTrue(str_contains($start->renderToString(), 'Zobrazit QR kód'));
		self::assertNull($start->totpSecret);
		self::assertNull($this->page('beginForm', ['password' => 'incorrect'])->totpSecret);

		$this->submitAndRedirect('beginForm', ['password' => 'test-password']);
		$pending = $this->page();
		$secret = $pending->totpSecret;
		self::assertNotEmpty($secret);
		self::assertNotEmpty($pending->qrCode);
		$html = $pending->renderToString();
		self::assertTrue(str_contains($html, 'data:image/svg+xml;base64,' . $pending->qrCode));
		self::assertTrue(str_contains($html, 'autocomplete="one-time-code"'));
		self::assertTrue(str_contains($html, 'inputmode="numeric"'));
		self::assertTrue(str_contains($html, 'maxlength="6"'));
		self::assertSame(1, substr_count($html, 'name="code"'));
		self::assertSame(6, substr_count($html, 'slot === '));
		self::assertFalse(str_contains($html, 'Použít záložní kód'));
		self::assertNotSame($secret, $this->getService(TwoFactorSetupSession::class)->find($this->account));

		$totp = TOTP::createFromSecret($secret, new TotpClock($this->getDatetimeFactory()));
		$wrong = $this->incorrectCode($secret);
		self::assertNull($this->page('confirmForm', ['code' => $wrong])->enabledAt);
		$code = $totp->now();
		$confirmed = $this->page('confirmForm', ['code' => $code]);
		self::assertNotNull($confirmed->enabledAt);
		self::assertCount(10, $confirmed->recoveryCodes);
		$backup = $confirmed->recoveryCodes[0];
		self::assertTrue(str_contains($confirmed->renderToString(), $backup));
		self::assertNull($this->getService(TwoFactorSetupSession::class)->find($this->account));
		$this->reloadAccount();
		$this->assertStoredSecurely($secret, $backup);

		$status = $this->page();
		self::assertSame([], $status->recoveryCodes);
		self::assertNull($status->totpSecret);
		$html = $status->renderToString();
		self::assertFalse(str_contains($html, $backup) || str_contains($html, $secret));
		self::assertTrue(str_contains($html, 'Vypnout TOTP'));
		self::assertSame(2, substr_count($html, 'autocomplete="one-time-code"'));
		self::assertSame(2, substr_count($html, 'data-otp="totp"'));
		self::assertSame(1, substr_count($html, 'Použít kód z aplikace'));

		$password = ['password' => 'test-password'];
		self::assertNotNull($this->page('disableForm', $password + ['code' => $code])->enabledAt);
		$this->now = $this->now->modify('+30 seconds');
		$regenerate = $this->page('regenerateForm', $password + ['code' => $totp->now()]);
		$newCodes = $regenerate->recoveryCodes;
		self::assertCount(10, $newCodes);
		$this->reloadAccount();
		$this->assertStoredSecurely($secret, $newCodes[0]);
		self::assertNotNull($this->page('disableForm', $password + ['code' => $backup])->enabledAt);
		$failed = $this->page('disableForm', ['password' => 'incorrect', 'code' => $newCodes[0]]);
		$html = $failed->renderToString();
		self::assertFalse(str_contains($html, $newCodes[0]));
		self::assertSame(1, substr_count($html, 'data-otp="recovery"'));
		$this->submitAndRedirect('disableForm', $password + ['code' => $newCodes[0]]);
		self::assertNull($this->page()->enabledAt);
	}

	public function testExpiredLoginDoesNotSaveSubmittedCredentialsForLater(): void
	{
		$this->getService(CurrentAppAdminGetter::class)->endApiRequest();
		$response = $this->request('beginForm', ['password' => 'test-password']);
		self::assertInstanceOf(RedirectResponse::class, $response);
		self::assertStringNotContainsString('backlink', $response->getUrl());
		self::assertNull($this->getService(TwoFactorSetupSession::class)->find($this->account));
	}

	public function testInvalidKeyDoesNotStartSetup(): void
	{
		file_put_contents($this->file, '');
		$response = $this->page('beginForm', ['password' => 'test-password']);
		self::assertTrue(str_contains($response->renderToString(), 'Šifrovací klíč TOTP'));
		self::assertNull($response->totpSecret);
		self::assertNull($this->getService(TwoFactorSetupSession::class)->find($this->account));
	}

	public function testSetupIsScopedToCurrentAccountAndSessionAndCanBeCancelled(): void
	{
		$facade = $this->getService(TwoFactorAuthenticationFacade::class);
		self::assertTrue($facade->beginSetup($this->account, 'test-password'));
		self::assertNull($facade->pendingSecret($this->createAccount()));
		$secret = $facade->pendingSecret($this->account);
		self::assertNotEmpty($secret);
		$this->sessionId = 'new';
		self::assertNull($this->getService(TwoFactorSetupSession::class)->find($this->account));
		$this->sessionId = 'initial';
		$this->submitAndRedirect('cancelForm', []);
		self::assertNull($facade->pendingSecret($this->account));
		$code = TOTP::createFromSecret($secret, new TotpClock($this->getDatetimeFactory()))->now();
		self::assertNull($facade->confirmSetup($this->account, $code));
		self::assertNull($this->getService(TwoFactorAuthenticationRepository::class)->findForAccount($this->account));
	}

	public function testAttemptLimitExpiresAndFreshCodeCanDisablePairing(): void
	{
		$facade = $this->getService(TwoFactorAuthenticationFacade::class);
		for ($i = 0; $i < 5; $i++) {
			self::assertFalse($facade->beginSetup($this->account, 'incorrect'));
		}

		$blocked = $this->page('beginForm', ['password' => 'test-password']);
		self::assertTrue(str_contains($blocked->renderToString(), 'Příliš mnoho pokusů'));
		$this->now = $this->now->modify('+5 minutes');
		self::assertTrue($facade->beginSetup($this->account, 'test-password'));
		$secret = $facade->pendingSecret($this->account);
		self::assertNotEmpty($secret);
		$totp = TOTP::createFromSecret($secret, new TotpClock($this->getDatetimeFactory()));
		self::assertNotNull($facade->confirmSetup($this->account, $totp->now()));
		self::assertFalse($facade->beginSetup($this->account, 'test-password'));
		$this->now = $this->now->modify('+30 seconds');
		self::assertFalse($facade->disable($this->account, 'incorrect', $totp->now()));
		self::assertTrue($facade->disable($this->account, 'test-password', $totp->now()));
	}

	public function testFeatureCanBeDisabledWithoutKey(): void
	{
		$this->replaceService(TwoFactorConfig::class, new TwoFactorConfig(false, 5, 5, 5, 10, 7));
		file_put_contents($this->file, '');
		$this->expectException(BadRequestException::class);
		$this->expectExceptionCode(404);
		$this->page();
	}

	private function assertStoredSecurely(string $secret, string $recoveryCode): void
	{
		$connection = $this->getService(Connection::class);
		$authentication = $this->getService(TwoFactorAuthenticationRepository::class)->findForAccount($this->account);
		self::assertNotNull($authentication);
		self::assertFalse(str_contains($authentication->getEncryptedSecret(), $secret));
		$hashes = $connection->fetchFirstColumn(
			'SELECT code_hash FROM two_factor_recovery_code WHERE two_factor_authentication_id = ?',
			[$authentication->getIdToString()],
		);
		self::assertCount(10, $hashes);
		foreach ($hashes as $hash) {
			self::assertNotSame($recoveryCode, $hash);
		}
	}

	private function reloadAccount(): void
	{
		$id = $this->account->getId();
		$this->getService(EntityManagerInterface::class)->clear();
		$this->account = $this->getService(AppAdminRepository::class)->findById($id);
		$this->getService(CurrentAppAdminGetter::class)->setApiAppAdmin($this->account);
	}

	/** @param array<string, string> $data */
	private function page(string|null $form = null, array $data = []): TwoFactorSettingsTemplate
	{
		$response = $this->request($form, $data);
		self::assertInstanceOf(TextResponse::class, $response);
		$template = $response->getSource();
		self::assertInstanceOf(TwoFactorSettingsTemplate::class, $template);
		return $template;
	}

	/** @param array<string, string> $data */
	private function submitAndRedirect(string $form, array $data): void
	{
		self::assertInstanceOf(RedirectResponse::class, $this->request($form, $data));
	}

	/** @param array<string, string> $data */
	private function request(string|null $form, array $data): Response
	{
		$presenter = $this->getService(IPresenterFactory::class)->createPresenter('Admin:TwoFactorSettings');
		self::assertInstanceOf(TwoFactorSettingsPresenter::class, $presenter);
		$presenter->autoCanonicalize = false;
		if ($form !== null) {
			$data['_do'] = $form . '-submit';
		}

		return $presenter->run(new Request(
			'Admin:TwoFactorSettings',
			$form === null ? 'GET' : 'POST',
			['action' => 'default'],
			$data,
		));
	}

}
