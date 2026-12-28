<?php

declare(strict_types = 1);

namespace App\Notification\Command;

use App\Admin\AppAdminRepository;
use App\Doctrine\NoEntityFoundException;
use App\Notification\NotificationChannelEnum;
use App\Notification\NotificationFacade;
use App\Notification\NotificationTypeEnum;
use App\Utils\TypeValidator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('notification:test', 'Create a desktop-only test notification for one account.')]
class TestDesktopNotificationCommand extends Command
{

	public function __construct(
		private readonly AppAdminRepository $users,
		private readonly NotificationFacade $notifications,
	)
	{
		parent::__construct();
	}

	protected function configure(): void
	{
		$this->addArgument('username', InputArgument::REQUIRED, 'Username signed in on the desktop');
		$this->addOption(
			'message',
			null,
			InputOption::VALUE_REQUIRED,
			'Custom notification text (up to 240 characters, no four-byte characters such as emoji)',
			'Oznámení ze serveru fungují. Kliknutím otevřete přehled portfolia.',
		);
		$this->setHelp(
			'Sign in and enable desktop notifications before running this command. Allow one minute for polling.',
		);
	}

	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$username = trim(TypeValidator::validateString($input->getArgument('username')));
		$message = trim(TypeValidator::validateString($input->getOption('message')));
		if ($username === '' || $message === '' || mb_strlen($message) > 240) {
			$output->writeln('<error>Provide a username and a message of 1 to 240 characters.</error>');
			return self::INVALID;
		}

		if (preg_match('/[\x{10000}-\x{10FFFF}]/u', $message) !== 0) {
			$output->writeln('<error>Use a message without emoji or other four-byte characters.</error>');
			return self::INVALID;
		}

		try {
			$recipient = $this->users->findByUsername($username);
		} catch (NoEntityFoundException) {
			$output->writeln('<error>Unknown username. No notification was created.</error>');
			return self::INVALID;
		}

		$this->notifications->createForRecipient(
			$recipient,
			NotificationTypeEnum::DESKTOP_TEST,
			[NotificationChannelEnum::DESKTOP],
			$message,
		);
		$output->writeln('Desktop test notification saved. The signed-in app checks for new messages every minute.');
		return self::SUCCESS;
	}

}
