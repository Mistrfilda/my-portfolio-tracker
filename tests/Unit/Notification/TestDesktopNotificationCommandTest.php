<?php

declare(strict_types = 1);

namespace App\Test\Unit\Notification;

use App\Admin\AppAdmin;
use App\Admin\AppAdminRepository;
use App\Doctrine\NoEntityFoundException;
use App\Notification\Command\TestDesktopNotificationCommand;
use App\Notification\NotificationChannelEnum;
use App\Notification\NotificationFacade;
use App\Notification\NotificationTypeEnum;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class TestDesktopNotificationCommandTest extends TestCase
{

	public function testDefaultMessageIsPersonalAndDesktopOnly(): void
	{
		$recipient = $this->createStub(AppAdmin::class);
		$users = $this->createMock(AppAdminRepository::class);
		$users->expects(self::once())->method('findByUsername')->with('alice')->willReturn($recipient);
		$notifications = $this->createMock(NotificationFacade::class);
		$notifications->expects(self::once())->method('createForRecipient')->with(
			self::identicalTo($recipient),
			NotificationTypeEnum::DESKTOP_TEST,
			[NotificationChannelEnum::DESKTOP],
			self::stringContains('Oznámení ze serveru'),
		);
		$tester = new CommandTester(new TestDesktopNotificationCommand($users, $notifications));
		self::assertSame(Command::SUCCESS, $tester->execute(['username' => 'alice']));
	}

	public function testInvalidInputAndUnknownRecipientsNeverCreateNotifications(): void
	{
		$users = $this->createMock(AppAdminRepository::class);
		$users->expects(self::once())->method('findByUsername')->with('missing')
			->willThrowException(new NoEntityFoundException());
		$notifications = $this->createMock(NotificationFacade::class);
		$notifications->expects(self::never())->method('create');
		$notifications->expects(self::never())->method('createForRecipient');
		$tester = new CommandTester(new TestDesktopNotificationCommand($users, $notifications));
		foreach ([
			['username' => ' '],
			['username' => 'alice', '--message' => ' '],
			['username' => 'alice', '--message' => str_repeat('ž', 241)],
			['username' => 'alice', '--message' => 'Ahoj z backendu 🚀'],
			['username' => 'missing'],
		] as $input) {
			self::assertSame(Command::INVALID, $tester->execute($input));
		}
	}

}
