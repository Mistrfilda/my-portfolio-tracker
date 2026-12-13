<?php

declare(strict_types = 1);

namespace Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213102337 extends AbstractMigration
{

	public function getDescription(): string
	{
		return 'Add stock broker accounts, nullable broker relation on stock positions, and structured investor profile fields on AI analysis settings';
	}

	public function isTransactional(): bool
	{
		// MariaDB schema changes commit implicitly.
		return false;
	}

	public function up(Schema $schema): void
	{
		$columnMeta = $this->connection->fetchAssociative(
			"SELECT CHARACTER_SET_NAME, COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'app_admin' AND COLUMN_NAME = 'id'",
		);
		$charset = is_array($columnMeta) && is_string($columnMeta['CHARACTER_SET_NAME'] ?? null)
			? $columnMeta['CHARACTER_SET_NAME']
			: 'utf8';
		$collation = is_array($columnMeta) && is_string($columnMeta['COLLATION_NAME'] ?? null)
			? $columnMeta['COLLATION_NAME']
			: 'utf8_unicode_ci';

		$this->addSql(sprintf(
			'CREATE TABLE stock_broker_account (provider VARCHAR(255) NOT NULL, name VARCHAR(120) NOT NULL, account_type VARCHAR(255) NOT NULL, default_currency VARCHAR(255) DEFAULT NULL, notes LONGTEXT DEFAULT NULL, is_default TINYINT NOT NULL, is_active TINYINT NOT NULL, id CHAR(36) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, app_admin_id CHAR(36) NOT NULL, INDEX IDX_6DB7EC156CABE2BD (app_admin_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET %s COLLATE `%s` ENGINE = InnoDB',
			$charset,
			$collation,
		));
		$this->addSql('ALTER TABLE stock_broker_account ADD CONSTRAINT FK_6DB7EC156CABE2BD FOREIGN KEY (app_admin_id) REFERENCES app_admin (id)');
		$this->addSql('ALTER TABLE stock_ai_analysis_settings ADD tax_residence VARCHAR(255) DEFAULT \'CZ\' NOT NULL, ADD tax_notes LONGTEXT DEFAULT NULL, ADD base_currency VARCHAR(255) DEFAULT \'CZK\' NOT NULL, ADD strategy VARCHAR(255) DEFAULT \'dividend_and_total_return\' NOT NULL, ADD investment_horizon VARCHAR(255) DEFAULT \'10_plus_years\' NOT NULL, ADD risk_tolerance VARCHAR(255) DEFAULT \'medium\' NOT NULL, ADD max_single_position_percent DOUBLE PRECISION DEFAULT NULL, ADD max_sector_percent DOUBLE PRECISION DEFAULT NULL, ADD monthly_contribution_amount INT DEFAULT NULL, ADD consider_capital_gains_tax_test TINYINT DEFAULT 1 NOT NULL');
		$this->addSql(sprintf(
			'ALTER TABLE stock_position ADD broker_account_id CHAR(36) CHARACTER SET %s COLLATE `%s` DEFAULT NULL',
			$charset,
			$collation,
		));
		$this->addSql('ALTER TABLE stock_position ADD CONSTRAINT FK_9EAB0B7ABA9FABC FOREIGN KEY (broker_account_id) REFERENCES stock_broker_account (id) ON DELETE SET NULL');
		$this->addSql('CREATE INDEX IDX_9EAB0B7ABA9FABC ON stock_position (broker_account_id)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE stock_position DROP FOREIGN KEY FK_9EAB0B7ABA9FABC');
		$this->addSql('DROP INDEX IDX_9EAB0B7ABA9FABC ON stock_position');
		$this->addSql('ALTER TABLE stock_position DROP broker_account_id');
		$this->addSql('ALTER TABLE stock_ai_analysis_settings DROP tax_residence, DROP tax_notes, DROP base_currency, DROP strategy, DROP investment_horizon, DROP risk_tolerance, DROP max_single_position_percent, DROP max_sector_percent, DROP monthly_contribution_amount, DROP consider_capital_gains_tax_test');
		$this->addSql('ALTER TABLE stock_broker_account DROP FOREIGN KEY FK_6DB7EC156CABE2BD');
		$this->addSql('DROP TABLE stock_broker_account');
	}

}
