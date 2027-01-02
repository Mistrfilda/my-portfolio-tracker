<?php

declare(strict_types = 1);

namespace Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102131250 extends AbstractMigration
{

	public function getDescription(): string
	{
		return 'Show the browser name and last sign-in for trusted TOTP devices';
	}

	public function isTransactional(): bool
	{
		return false;
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE two_factor_trusted_device
			ADD device_name VARCHAR(64) DEFAULT NULL, ADD last_used_at DATETIME DEFAULT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE two_factor_trusted_device DROP device_name, DROP last_used_at');
	}

}
