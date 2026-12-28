<?php

declare(strict_types = 1);

namespace App\Test\Integration\Notification;

use App\Admin\AppAdmin;
use App\Notification\Command\TestDesktopNotificationCommand;
use App\Notification\Notification;
use App\Notification\NotificationChannelEnum;
use App\Notification\NotificationParameterEnum;
use App\Notification\NotificationRepository;
use App\Notification\NotificationTypeEnum;
use App\Notification\RabbitMQ\NotificationProducer;
use App\Test\Integration\Api\ApiTestCase;
use App\Utils\TypeValidator;
use Doctrine\ORM\EntityManagerInterface;
use Mistrfilda\Amqp\RabbitMQPublisher;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Utils\Json;
use Ramsey\Uuid\Uuid;
use Slim\Psr7\Factory\ServerRequestFactory;
use Symfony\Component\Console\Tester\CommandTester;

class NotificationApiTest extends ApiTestCase
{

	public function testRequiresPortfolioUserAndValidQuery(): void
	{
		$clientToken = $this->getOAuthAccessToken(['portfolio:read']);
		$wrongScope = $this->getUserOAuthAccessToken($this->legacyApiAdmin);
		$token = $this->getUserOAuthAccessToken($this->legacyApiAdmin, ['portfolio:read']);
		foreach (['', '/history'] as $path) {
			$request = new ServerRequestFactory()->createServerRequest('GET', '/api/v1/notifications' . $path);
			self::assertSame(401, $this->app->handle($request)->getStatusCode());
			$this->page($clientToken, status: 403, path: $path);
			$this->page($wrongScope, status: 403, path: $path);
			foreach (['cursor=invalid', 'cursor=v1.1234567890.broken', 'limit=0', 'limit=51'] as $query) {
				self::assertSame('invalid_request', $this->page($token, $query, 400, $path)['error']);
			}
		}
	}

	public function testHistoryPaginatesBackwardsIndependentlyOfBannerDelivery(): void
	{
		$em = $this->getService(EntityManagerInterface::class);
		$token = $this->getUserOAuthAccessToken($this->legacyApiAdmin, ['portfolio:read']);
		$time = $this->createDatetime('2020-03-10 12:00:00');
		$this->useClock($time);
		$empty = $this->page($token, path: '/history');
		self::assertSame([], $empty['items']);
		self::assertNull($empty['nextCursor']);
		$channel = [NotificationChannelEnum::DESKTOP];
		$older = new Notification(
			NotificationTypeEnum::NEW_DIVIDEND,
			$channel,
			'Dividend',
			$time->deductDaysFromDatetime(1),
		);
		$em->persist($older);
		$expected = [];
		foreach (['First', 'Second', 'Third'] as $message) {
			$goal = new Notification(
				NotificationTypeEnum::GOALS_UPDATES,
				$channel,
				$message,
				$time,
				recipient: $this->legacyApiAdmin,
			);
			$em->persist($goal);
			$expected[] = $goal->getId()->toString();
		}

		$em->flush();
		$em->clear();
		$initial = $this->page($token, path: '/history');
		self::assertSame(['Dividend'], array_column(TypeValidator::validateArray($initial['items']), 'body'));
		$time = $time->addSecondsToDatetime(1);
		$poll = $this->page($token);
		$this->page($token, 'cursor=' . TypeValidator::validateString($poll['nextCursor']), 400, '/history');
		$first = $this->page($token, 'limit=2', path: '/history');
		$cursor = 'cursor=' . TypeValidator::validateString($first['nextCursor']);
		$this->page($token, $cursor, 400);
		$em->persist(new Notification(NotificationTypeEnum::NEW_DIVIDEND, $channel, 'New arrival', $time));
		$em->flush();
		$time = $time->addSecondsToDatetime(1);
		$second = $this->page($token, $cursor . '&limit=2', path: '/history');
		self::assertNull($second['nextCursor']);
		rsort($expected);
		$expected[] = $older->getId()->toString();
		$items = array_merge(
			TypeValidator::validateArray($first['items']),
			TypeValidator::validateArray($second['items']),
		);
		self::assertSame($expected, array_column($items, 'id'));
		$next = $this->page($token, 'cursor=' . TypeValidator::validateString($poll['nextCursor']));
		self::assertSame(['New arrival'], array_column(TypeValidator::validateArray($next['items']), 'body'));
	}

	public function testDesktopFeedIsScopedAndStableAcrossPagesAndOpenSeconds(): void
	{
		$em = $this->getService(EntityManagerInterface::class);
		$time = $this->createDatetime();
		$name = 'other-' . bin2hex(random_bytes(5));
		$other = new AppAdmin($name, $name, $name . '@example.test', 'unused', $time, false, false);
		$em->persist($other);
		$both = [NotificationChannelEnum::DISCORD, NotificationChannelEnum::DESKTOP];
		$em->persist(
			new Notification(NotificationTypeEnum::NEW_DIVIDEND, $both, 'History', $time->deductDaysFromDatetime(1)),
		);
		$em->flush();
		$token = $this->getUserOAuthAccessToken($this->legacyApiAdmin, ['portfolio:read']);
		$otherToken = $this->getUserOAuthAccessToken($other, ['portfolio:read']);
		$this->useClock($time);
		$start = $this->page($token);
		self::assertSame([], $start['items']);
		self::assertFalse($start['hasMore']);
		$cursor = 'cursor=' . TypeValidator::validateString($start['nextCursor']);
		$dividend = new Notification(NotificationTypeEnum::NEW_DIVIDEND, $both, "**Acme**\n\n5 USD", $time);
		$dividend->notificationSent();
		$goal = new Notification(
			NotificationTypeEnum::GOALS_UPDATES,
			$both,
			'**Milník**',
			$time,
			recipient: $this->legacyApiAdmin,
		);
		$trends = ['trends' => [['name' => 'Acme', 'trend' => 3], ['name' => 'Beta', 'trend' => -5]]];
		$market = new Notification(NotificationTypeEnum::ASSET_TRENDS, $both, 'Asset trends', $time, $trends);
		$market->addParameter(NotificationParameterEnum::TREND_DAYS_THRESHOLD, 7);
		$portu = new Notification(
			NotificationTypeEnum::ASSET_TRENDS,
			[NotificationChannelEnum::DESKTOP],
			'Portu trends',
			$time,
			$trends,
			$other,
		);
		$em->persist(
			new Notification(NotificationTypeEnum::NEW_DIVIDEND, [NotificationChannelEnum::DISCORD], 'Skip', $time),
		);
		$em->persist(new Notification(
			NotificationTypeEnum::GOALS_UPDATES,
			[NotificationChannelEnum::DISCORD],
			'Personal Discord only',
			$time,
			recipient: $this->legacyApiAdmin,
		));
		foreach ([$dividend, $goal, $market, $portu] as $notification) {
			$em->persist($notification);
		}

		$em->flush();
		$em->clear();
		self::assertSame($start, $this->page($token, $cursor));
		$time = $time->addSecondsToDatetime(1);
		$first = $this->page($token, $cursor . '&limit=2');
		self::assertTrue($first['hasMore']);
		$second = $this->page($token, 'cursor=' . TypeValidator::validateString($first['nextCursor']) . '&limit=2');
		self::assertFalse($second['hasMore']);
		$items = array_merge(
			TypeValidator::validateArray($first['items']),
			TypeValidator::validateArray($second['items']),
		);
		$expected = [$dividend->getId()->toString(), $goal->getId()->toString(), $market->getId()->toString()];
		sort($expected);
		self::assertSame($expected, array_column($items, 'id'));
		$bodies = array_column($items, 'body', 'target');
		self::assertSame('Acme 5 USD', $bodies['dividends']);
		self::assertSame('Milník', $bodies['goals']);
		self::assertSame('Za 7 dní · Beta -5,00 % · Acme +3,00 %', $bodies['overview']);
		$foreign = $this->page($otherToken, $cursor);
		$history = $this->page($token, 'limit=3', path: '/history');
		self::assertSame(array_reverse($items), $history['items']);
		$foreignHistory = $this->page($otherToken, 'limit=3', path: '/history');
		self::assertSame(array_reverse(TypeValidator::validateArray($foreign['items'])), $foreignHistory['items']);
		self::assertEqualsCanonicalizing(
			['dividends', 'overview', 'portu'],
			array_column(TypeValidator::validateArray($foreign['items']), 'target'),
		);
		$empty = $this->page($token, 'cursor=' . TypeValidator::validateString($second['nextCursor']));
		self::assertSame([], $empty['items']);
		self::assertSame($second['nextCursor'], $empty['nextCursor']);

		$em->persist(new Notification(NotificationTypeEnum::ASSET_TRENDS, $both, 'Asset trends', $time, [
			'trends' => [['name' => 'Missing value']],
		]));
		$em->flush();
		$time = $time->addSecondsToDatetime(1);
		$later = $this->page($token, 'cursor=' . TypeValidator::validateString($empty['nextCursor']));
		self::assertSame(['Výrazné pohyby cen'], array_column(TypeValidator::validateArray($later['items']), 'body'));
	}

	public function testCommandCreatesOnlyAPersonalDesktopNotification(): void
	{
		$em = $this->getService(EntityManagerInterface::class);
		$name = 'recipient-' . bin2hex(random_bytes(5));
		$time = $this->createDatetime();
		$recipient = new AppAdmin($name, $name, $name . '@example.test', 'unused', $time, false, false);
		$em->persist($recipient);
		$em->flush();
		$token = $this->getUserOAuthAccessToken($recipient, ['portfolio:read']);
		$otherToken = $this->getUserOAuthAccessToken($this->legacyApiAdmin, ['portfolio:read']);
		$time = $time->addMinutesToDatetime(2);
		$this->useClock($time);
		$publisher = $this->createMock(RabbitMQPublisher::class);
		$publisher->expects($this->never())->method('publish');
		foreach ($this->container->findByType(NotificationProducer::class) as $service) {
			$this->container->removeService($service);
			$this->container->addService($service, new NotificationProducer($publisher, 'test-notifications'));
		}

		$cursor = 'cursor=' . TypeValidator::validateString($this->page($token)['nextCursor']);
		$command = new CommandTester($this->getService(TestDesktopNotificationCommand::class));
		self::assertSame(0, $command->execute(['username' => $name, '--message' => 'Zkouška z příkazové řádky']));
		$em->clear();
		$time = $time->addSecondsToDatetime(1);
		$items = TypeValidator::validateArray($this->page($token, $cursor)['items']);
		self::assertCount(1, $items);
		$item = TypeValidator::validateArray($items[0]);
		self::assertSame('Test oznámení', $item['title']);
		self::assertSame('Zkouška z příkazové řádky', $item['body']);
		self::assertSame('overview', $item['target']);
		self::assertSame([], $this->page($otherToken, $cursor)['items']);
		$id = Uuid::fromString(TypeValidator::validateString($item['id']));
		$notification = $this->getService(NotificationRepository::class)->getById($id);
		self::assertSame(NotificationTypeEnum::DESKTOP_TEST, $notification->getNotificationTypeEnum());
		self::assertSame([NotificationChannelEnum::DESKTOP], $notification->getNotificationChannels());
	}

	private function useClock(ImmutableDateTime &$time): void
	{
		$clock = self::createStub(DatetimeFactory::class);
		$clock->method('createNow')->willReturnCallback(static function () use (&$time): ImmutableDateTime {
			return $time;
		});
		foreach ($this->container->findByType(DatetimeFactory::class) as $service) {
			$this->container->removeService($service);
			$this->container->addService($service, $clock);
		}
	}

	/** @return array<mixed> */
	private function page(string $token, string $query = '', int $status = 200, string $path = ''): array
	{
		$request = new ServerRequestFactory()->createServerRequest(
			'GET',
			'/api/v1/notifications' . $path . '?' . $query,
		)
			->withHeader('Authorization', 'Bearer ' . $token);
		$response = $this->app->handle($request);
		self::assertSame($status, $response->getStatusCode(), (string) $response->getBody());
		self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
		return TypeValidator::validateArray(Json::decode((string) $response->getBody(), forceArrays: true));
	}

}
