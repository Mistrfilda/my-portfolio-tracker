<?php

declare(strict_types = 1);

namespace App\Test\Integration\Security;

use App\Admin\AppAdmin;
use App\Security\TwoFactor\TotpSecretEncryptor;
use App\Security\TwoFactor\TotpService;
use App\Security\TwoFactor\TwoFactorSetupSession;
use App\Test\Integration\IntegrationTestCase;
use App\UI\Extension\Vite\ViteAssetsFactory;
use Doctrine\ORM\EntityManagerInterface;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Bootstrap\Configurator;
use Nette\Http\IRequest;
use Nette\Http\Request as HttpRequest;
use Nette\Http\Session;
use Nette\Http\SessionSection;
use Nette\Http\UrlScript;
use Nette\Security\Passwords;
use Ramsey\Uuid\Uuid;

abstract class TwoFactorTestCase extends IntegrationTestCase
{

	protected AppAdmin $account;

	protected string $file;

	protected ImmutableDateTime $now;

	protected string $sessionId = 'initial';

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
		$prefix = 'test.' . Uuid::uuid4()->toString() . '.';
		$session = self::createStub(Session::class);
		$session->method('getId')->willReturnCallback(fn (): string => $this->sessionId);
		$session->method('getSection')->willReturnCallback(
			static fn (string $name): SessionSection => new SessionSection($session, $prefix . $name),
		);
		$this->replaceService(Session::class, $session);

		$this->account = $this->createAccount();
	}

	protected function tearDown(): void
	{
		$this->getService(TwoFactorSetupSession::class)->clear();
		unlink($this->file);
		parent::tearDown();
	}

	protected function incorrectCode(string $secret): string
	{
		// At most two different codes can match the current and previous periods.
		foreach (['000000', '111111', '222222'] as $candidate) {
			if ($this->getService(TotpService::class)->verify($secret, $candidate) === null) {
				return $candidate;
			}
		}

		self::fail('Too many valid TOTP codes.');
	}

	protected function createAccount(): AppAdmin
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

	/** @param class-string $type */
	protected function replaceService(string $type, object $service): void
	{
		foreach ($this->container->findByType($type) as $name) {
			$this->container->removeService($name);
			$this->container->addService($name, $service);
		}
	}

}
