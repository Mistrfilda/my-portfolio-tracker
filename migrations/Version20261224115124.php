<?php

declare(strict_types = 1);

namespace Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224115124 extends AbstractMigration
{

	public function getDescription(): string
	{
		return 'Keep historical analysis and follow-up sources and remove Gemini processing state';
	}

	public function isTransactional(): bool
	{
		// MariaDB schema changes commit implicitly.
		return false;
	}

	public function up(Schema $schema): void
	{
		// Older analyses predate processing_source. Never replace an explicitly recorded source.
		$this->addSql("UPDATE stock_ai_analysis_run SET processing_source = 'gemini'
			WHERE processing_source IS NULL AND gemini_processing_status = 'completed'");

		$this->addSql('ALTER TABLE stock_ai_analysis_follow_up_question ADD processing_source VARCHAR(255) DEFAULT NULL');
		$this->addSql("UPDATE stock_ai_analysis_follow_up_question
			SET processing_source = CASE WHEN gemini_processing_status = 'completed' THEN 'gemini' ELSE 'manual' END
			WHERE raw_response IS NOT NULL");

		foreach (['stock_ai_analysis_run', 'stock_ai_analysis_follow_up_question'] as $table) {
			$this->addSql("ALTER TABLE $table DROP gemini_processing_status, DROP gemini_processing_queued_at,
				DROP gemini_processing_started_at, DROP gemini_processing_finished_at, DROP gemini_processing_error");
		}
	}

	public function down(Schema $schema): void
	{
		// Restore completed markers only. Queue timestamps and errors cannot be reconstructed.
		foreach (['stock_ai_analysis_run', 'stock_ai_analysis_follow_up_question'] as $table) {
			$this->addSql("ALTER TABLE $table ADD gemini_processing_status VARCHAR(255) DEFAULT NULL,
				ADD gemini_processing_queued_at DATETIME DEFAULT NULL, ADD gemini_processing_started_at DATETIME DEFAULT NULL,
				ADD gemini_processing_finished_at DATETIME DEFAULT NULL, ADD gemini_processing_error LONGTEXT DEFAULT NULL");
			$this->addSql("UPDATE $table SET gemini_processing_status = 'completed' WHERE processing_source = 'gemini'");
		}

		$this->addSql('ALTER TABLE stock_ai_analysis_follow_up_question DROP processing_source');
	}

}
