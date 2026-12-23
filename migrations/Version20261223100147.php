<?php

declare(strict_types = 1);

namespace Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223100147 extends AbstractMigration
{

	public function getDescription(): string
	{
		return 'Add optional issuer tax residence to stock assets';
	}

	public function isTransactional(): bool
	{
		// MariaDB schema changes commit implicitly.
		return false;
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE stock_asset ADD issuer_tax_country_code VARCHAR(2) DEFAULT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE stock_asset DROP issuer_tax_country_code');
	}

}
