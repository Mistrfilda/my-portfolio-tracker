<?php

declare(strict_types = 1);

namespace Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102122936 extends AbstractMigration
{

	public function getDescription(): string
	{
		return 'Store expiring trusted browser tokens for web TOTP logins';
	}

	public function isTransactional(): bool
	{
		return false;
	}

	public function up(Schema $schema): void
	{
		// Existing installations use either utf8mb3 or utf8mb4 for UUIDs.
		$column = $this->connection->fetchAssociative(
			"SELECT CHARACTER_SET_NAME, COLLATION_NAME FROM information_schema.COLUMNS
			 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'two_factor_authentication' AND COLUMN_NAME = 'id'",
		);
		$this->addSql(sprintf(
			'CREATE TABLE two_factor_trusted_device (
				token_hash VARCHAR(64) NOT NULL, expires_at DATETIME NOT NULL,
				id CHAR(36) NOT NULL, two_factor_authentication_id CHAR(36) NOT NULL,
				UNIQUE INDEX UNIQ_D90B9F81B3BC57DA (token_hash),
				INDEX IDX_D90B9F81DF975F11 (two_factor_authentication_id), PRIMARY KEY (id),
				CONSTRAINT FK_D90B9F81DF975F11 FOREIGN KEY (two_factor_authentication_id)
					REFERENCES two_factor_authentication (id) ON DELETE CASCADE
			) DEFAULT CHARACTER SET %s COLLATE %s ENGINE = InnoDB',
			$column['CHARACTER_SET_NAME'] ?? 'utf8',
			$column['COLLATION_NAME'] ?? 'utf8_unicode_ci',
		));
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP TABLE two_factor_trusted_device');
	}

}
