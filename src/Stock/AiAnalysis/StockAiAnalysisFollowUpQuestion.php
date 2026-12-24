<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis;

use App\Doctrine\CreatedAt;
use App\Doctrine\Entity;
use App\Doctrine\SimpleUuid;
use App\Doctrine\UpdatedAt;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Ramsey\Uuid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'stock_ai_analysis_follow_up_question')]
class StockAiAnalysisFollowUpQuestion implements Entity
{

	use SimpleUuid;
	use CreatedAt;
	use UpdatedAt;

	#[ORM\ManyToOne(targetEntity: StockAiAnalysisRun::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private StockAiAnalysisRun $stockAiAnalysisRun;

	#[ORM\Column(type: Types::TEXT)]
	private string $question;

	#[ORM\Column(type: Types::TEXT)]
	private string $generatedPrompt;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private string|null $rawResponse = null;

	#[ORM\Column(type: Types::STRING, nullable: true, enumType: StockAiAnalysisProcessingSourceEnum::class)]
	private StockAiAnalysisProcessingSourceEnum|null $processingSource = null;

	public function __construct(
		StockAiAnalysisRun $stockAiAnalysisRun,
		string $question,
		string $generatedPrompt,
		ImmutableDateTime $now,
	)
	{
		$this->id = Uuid::uuid4();
		$this->stockAiAnalysisRun = $stockAiAnalysisRun;
		$this->question = $question;
		$this->generatedPrompt = $generatedPrompt;
		$this->createdAt = $now;
		$this->updatedAt = $now;
	}

	public function setResponse(string $rawResponse, ImmutableDateTime $now): void
	{
		$this->rawResponse = $rawResponse;
		$this->processingSource = StockAiAnalysisProcessingSourceEnum::MANUAL;
		$this->updatedAt = $now;
	}

	public function getStockAiAnalysisRun(): StockAiAnalysisRun
	{
		return $this->stockAiAnalysisRun;
	}

	public function getQuestion(): string
	{
		return $this->question;
	}

	public function getGeneratedPrompt(): string
	{
		return $this->generatedPrompt;
	}

	public function getRawResponse(): string|null
	{
		return $this->rawResponse;
	}

	public function getProcessingSource(): StockAiAnalysisProcessingSourceEnum|null
	{
		return $this->processingSource;
	}

}
