<?php

declare(strict_types = 1);

namespace App\Test\Integration\Security;

use App\Admin\AppAdmin;
use App\Admin\AppAdminRepository;
use App\Admin\CurrentAppAdminGetter;
use App\Security\TwoFactor\TotpClock;
use App\Security\TwoFactor\TotpSecretEncryptor;
use App\Security\TwoFactor\TotpService;
use App\Security\TwoFactor\TwoFactorAuthenticationFacade;
use App\Security\TwoFactor\TwoFactorAuthenticationRepository;
use App\Security\TwoFactor\TwoFactorConfig;
use App\Security\TwoFactor\TwoFactorSetupSession;
use App\Security\TwoFactor\UI\TwoFactorSettingsPresenter;
use App\Security\TwoFactor\UI\TwoFactorSettingsTemplate;
use App\Test\Integration\IntegrationTestCase;
use App\UI\Extension\Vite\ViteAssetsFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Application\BadRequestException;
use Nette\Application\IPresenterFactory;
use Nette\Application\Request;
use Nette\Application\Response;
use Nette\Application\Responses\RedirectResponse;
use Nette\Application\Responses\TextResponse;
use Nette\Bootstrap\Configurator;
use Nette\Http\IRequest;
use Nette\Http\Request as HttpRequest;
use Nette\Http\Session;
use Nette\Http\SessionSection;
use Nette\Http\UrlScript;
use Nette\Security\Passwords;
use OTPHP\TOTP;
use Ramsey\Uuid\Uuid;

class TwoFactorSettingsTest extends IntegrationTestCase
{

	private AppAdmin $account;

	private string $file;

	private ImmutableDateTime $now;

	private string $sessionId = 'initial';

	protected function configureContainer(Configurator $configurator): void
	{
		$configurator->addConfig([
			'session' => ['autoStart' => 'never'],
			'parameters' => ['twoFactorAuthentication' => ['enabled' => true]],
		]);
	}

	protected function setUp(): void
	{
		parent::setUp();
		$file = tempnam(sys_get_temp_dir(), 'totp-test-');
		self::assertIsString($file);
		$this->file = $file;
		file_put_contents($file, random_bytes(32));
		$this->replaceService(TotpSecretEncryptor::class, new TotpSecretEncryptor($file));
		$this->replaceService(Passwords::class, Passwords::bcrypt(4));
		$this->replaceService(ViteAssetsFactory::class, self::createStub(ViteAssetsFactory::class));
		$this->replaceService(
			IRequest::class,
			new HttpRequest(new UrlScript('https://localhost/'), headers: ['Sec-Fetch-Site' => 'same-origin']),
		);

		$this->now = new ImmutableDateTime('2027-01-02 12:00:00');
		$clock = self::createStub(DatetimeFactory::class);
		$clock->method('createNow')->willReturnCallback(fn (): ImmutableDateTime => $this->now);
		$this->replaceService(DatetimeFactory::class, $clock);
		$session = self::createStub(Session::class);
		$session->method('getId')->willReturnCallback(fn (): string => $this->sessionId);
		$session->method('getSection')->willReturnCallback(
			static fn (string $name): SessionSection => new SessionSection($session, 'test.' . $name),
		);
		$this->replaceService(Session::class, $session);

		$this->account = $this->createAccount();
		$this->getService(CurrentAppAdminGetter::class)->setApiAppAdmin($this->account);
	}

	protected function tearDown(): void
	{
		$this->getService(TwoFactorSetupSession::class)->clear();
		unlink($this->file);
		parent::tearDown();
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
		self::assertFalse(str_contains($failed->renderToString(), $newCodes[0]));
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
		$this->replaceService(TwoFactorConfig::class, new TwoFactorConfig(false, 5, 5, 5, 10));
		file_put_contents($this->file, '');
		$this->expectException(BadRequestException::class);
		$this->expectExceptionCode(404);
		$this->page();
	}

	private function incorrectCode(string $secret): string
	{
		// At most two different codes can match the current and previous periods.
		foreach (['000000', '111111', '222222'] as $candidate) {
			if ($this->getService(TotpService::class)->verify($secret, $candidate) === null) {
				return $candidate;
			}
		}

		self::fail('Too many valid TOTP codes.');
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

	private function createAccount(): AppAdmin
	{
		$name = 'totp-' . Uuid::uuid4()->toString();
		$user = new AppAdmin(
			$name,
			$name,
			$name . '@example.org',
			$this->getService(Passwords::class)->hash('test-password'),
			$this->now,
			false,
			false,
		);
		$em = $this->getService(EntityManagerInterface::class);
		$em->persist($user);
		$em->flush();
		return $user;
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

	/** @param class-string $type */
	private function replaceService(string $type, object $service): void
	{
		foreach ($this->container->findByType($type) as $name) {
			$this->container->removeService($name);
			$this->container->addService($name, $service);
		}
	}

}
