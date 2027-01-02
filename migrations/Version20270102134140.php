<?php

declare(strict_types = 1);

namespace Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102134140 extends AbstractMigration
{

	public function getDescription(): string
	{
		return 'Version web sessions and index OAuth tokens by account for TOTP activation';
	}

	public function isTransactional(): bool
	{
		return false;
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE app_admin ADD session_version INT DEFAULT 0 NOT NULL');
		$this->addSql('CREATE INDEX oauth_token_user_idx ON oauth_token (user_id)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP INDEX oauth_token_user_idx ON oauth_token');
		$this->addSql('ALTER TABLE app_admin DROP session_version');
	}

}
