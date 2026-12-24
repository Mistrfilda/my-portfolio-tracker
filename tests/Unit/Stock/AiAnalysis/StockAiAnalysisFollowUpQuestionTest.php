<?php

declare(strict_types = 1);

namespace App\Test\Unit\Stock\AiAnalysis;

use App\Admin\AppAdmin;
use App\Stock\AiAnalysis\StockAiAnalysisFollowUpQuestion;
use App\Stock\AiAnalysis\StockAiAnalysisProcessingSourceEnum;
use App\Stock\AiAnalysis\StockAiAnalysisRun;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use PHPUnit\Framework\TestCase;

class StockAiAnalysisFollowUpQuestionTest extends TestCase
{

	public function testStoresQuestionPromptAndManualResponse(): void
	{
		$createdAt = new ImmutableDateTime('2026-05-24 10:00:00');
		$responseAt = new ImmutableDateTime('2026-05-24 11:00:00');
		$run = new StockAiAnalysisRun(
			$this->createStub(AppAdmin::class),
			'Original prompt',
			true,
			false,
			false,
			null,
			$createdAt,
		);

		$question = new StockAiAnalysisFollowUpQuestion(
			$run,
			'What changed since the original analysis?',
			'Generated follow-up prompt',
			$createdAt,
		);
		self::assertNull($question->getProcessingSource());
		$question->setResponse('Manual answer', $responseAt);

		self::assertSame($run, $question->getStockAiAnalysisRun());
		self::assertSame('What changed since the original analysis?', $question->getQuestion());
		self::assertSame('Generated follow-up prompt', $question->getGeneratedPrompt());
		self::assertSame('Manual answer', $question->getRawResponse());
		self::assertSame($createdAt, $question->getCreatedAt());
		self::assertSame($responseAt, $question->getUpdatedAt());
		self::assertSame(StockAiAnalysisProcessingSourceEnum::MANUAL, $question->getProcessingSource());
	}

}
