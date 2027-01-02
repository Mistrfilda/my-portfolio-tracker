<?php

declare(strict_types = 1);

namespace Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102102722 extends AbstractMigration
{

	public function getDescription(): string
	{
		return 'Store optional TOTP credentials and single-use recovery codes per account';
	}

	public function isTransactional(): bool
	{
		return false;
	}

	public function up(Schema $schema): void
	{
		// The UUID foreign key must match the collation of existing accounts.
		$column = $this->connection->fetchAssociative(
			"SELECT CHARACTER_SET_NAME, COLLATION_NAME FROM information_schema.COLUMNS
			 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'app_admin' AND COLUMN_NAME = 'id'",
		);
		$options = sprintf(
			' DEFAULT CHARACTER SET %s COLLATE `%s` ENGINE = InnoDB',
			$column['CHARACTER_SET_NAME'] ?? 'utf8',
			$column['COLLATION_NAME'] ?? 'utf8_unicode_ci',
		);
		$this->addSql('CREATE TABLE two_factor_authentication (
			encrypted_secret VARCHAR(255) NOT NULL, enabled_at DATETIME NOT NULL, last_used_time_step INT NOT NULL,
			id CHAR(36) NOT NULL, app_admin_id CHAR(36) NOT NULL,
			UNIQUE INDEX UNIQ_D4C1D9076CABE2BD (app_admin_id), PRIMARY KEY (id),
			CONSTRAINT FK_D4C1D9076CABE2BD FOREIGN KEY (app_admin_id) REFERENCES app_admin (id) ON DELETE CASCADE
		)' . $options);
		$this->addSql('CREATE TABLE two_factor_recovery_code (
			code_hash VARCHAR(255) NOT NULL, used_at DATETIME DEFAULT NULL, id CHAR(36) NOT NULL,
			created_at DATETIME NOT NULL, two_factor_authentication_id CHAR(36) NOT NULL,
			INDEX IDX_36B66B7FDF975F11 (two_factor_authentication_id), PRIMARY KEY (id),
			CONSTRAINT FK_36B66B7FDF975F11 FOREIGN KEY (two_factor_authentication_id)
				REFERENCES two_factor_authentication (id) ON DELETE CASCADE
		)' . $options);
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP TABLE two_factor_recovery_code');
		$this->addSql('DROP TABLE two_factor_authentication');
	}

}
