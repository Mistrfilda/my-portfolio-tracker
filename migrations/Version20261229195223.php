<?php

declare(strict_types = 1);

namespace Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229195223 extends AbstractMigration
{

	public function getDescription(): string
	{
		return 'Store portfolio goal names, calculator assumptions, dividend plans and pace warning state';
	}

	public function isTransactional(): bool
	{
		return false;
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE portfolio_goal ADD name VARCHAR(100) DEFAULT NULL, ADD scenario JSON DEFAULT NULL,
			ADD dividend_plan JSON DEFAULT NULL, ADD pace_warning_sent TINYINT DEFAULT 0 NOT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE portfolio_goal DROP name, DROP scenario, DROP dividend_plan, DROP pace_warning_sent');
	}

}
