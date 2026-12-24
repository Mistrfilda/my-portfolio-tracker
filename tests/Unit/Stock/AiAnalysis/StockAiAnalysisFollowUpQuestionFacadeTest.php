<?php

declare(strict_types = 1);

namespace App\Test\Unit\Stock\AiAnalysis;

use App\Admin\AppAdmin;
use App\Stock\AiAnalysis\StockAiAnalysisFollowUpPromptGenerator;
use App\Stock\AiAnalysis\StockAiAnalysisFollowUpQuestion;
use App\Stock\AiAnalysis\StockAiAnalysisFollowUpQuestionFacade;
use App\Stock\AiAnalysis\StockAiAnalysisFollowUpQuestionRepository;
use App\Stock\AiAnalysis\StockAiAnalysisRun;
use App\Stock\AiAnalysis\StockAiAnalysisRunRepository;
use App\Test\UpdatedTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

class StockAiAnalysisFollowUpQuestionFacadeTest extends TestCase
{

	public function testCreatesQuestionWithGeneratedPrompt(): void
	{
		$now = new ImmutableDateTime('2026-05-24 10:00:00');
		$runId = Uuid::uuid4();
		$run = new StockAiAnalysisRun(
			$this->createStub(AppAdmin::class),
			'Original prompt',
			true,
			false,
			false,
			null,
			$now,
		);
		$runRepository = UpdatedTestCase::createMockWithIgnoreMethods(StockAiAnalysisRunRepository::class);
		$questionRepository = UpdatedTestCase::createMockWithIgnoreMethods(
			StockAiAnalysisFollowUpQuestionRepository::class,
		);
		$promptGenerator = UpdatedTestCase::createMockWithIgnoreMethods(StockAiAnalysisFollowUpPromptGenerator::class);
		$entityManager = UpdatedTestCase::createMockWithIgnoreMethods(EntityManagerInterface::class);
		$datetimeFactory = UpdatedTestCase::createMockWithIgnoreMethods(DatetimeFactory::class);

		$runRepository->shouldReceive('getById')
			->withArgs(static fn ($id): bool => $id->equals($runId))
			->once()
			->andReturn($run);
		$promptGenerator->shouldReceive('generate')
			->with($run, 'What changed?')
			->once()
			->andReturn('Generated follow-up prompt');
		$datetimeFactory->shouldReceive('createNow')
			->once()
			->andReturn($now);
		$entityManager->shouldReceive('persist')
			->once()
			->withArgs(
				static fn (StockAiAnalysisFollowUpQuestion $question): bool => $question->getQuestion() === 'What changed?'
					&& $question->getGeneratedPrompt() === 'Generated follow-up prompt',
			);
		$entityManager->shouldReceive('flush')
			->once();

		$facade = new StockAiAnalysisFollowUpQuestionFacade(
			$runRepository,
			$questionRepository,
			$promptGenerator,
			$entityManager,
			$datetimeFactory,
		);
		$question = $facade->createQuestion($runId->toString(), 'What changed?');

		self::assertSame($run, $question->getStockAiAnalysisRun());
		self::assertSame('What changed?', $question->getQuestion());
		self::assertSame('Generated follow-up prompt', $question->getGeneratedPrompt());
	}

	public function testStoresManualResponse(): void
	{
		$createdAt = new ImmutableDateTime('2026-05-24 10:00:00');
		$responseAt = new ImmutableDateTime('2026-05-24 11:00:00');
		$questionId = Uuid::uuid4();
		$run = new StockAiAnalysisRun(
			$this->createStub(AppAdmin::class),
			'Original prompt',
			true,
			false,
			false,
			null,
			$createdAt,
		);
		$question = new StockAiAnalysisFollowUpQuestion($run, 'Question', 'Generated prompt', $createdAt);
		$runRepository = UpdatedTestCase::createMockWithIgnoreMethods(StockAiAnalysisRunRepository::class);
		$questionRepository = UpdatedTestCase::createMockWithIgnoreMethods(
			StockAiAnalysisFollowUpQuestionRepository::class,
		);
		$promptGenerator = UpdatedTestCase::createMockWithIgnoreMethods(StockAiAnalysisFollowUpPromptGenerator::class);
		$entityManager = UpdatedTestCase::createMockWithIgnoreMethods(EntityManagerInterface::class);
		$datetimeFactory = UpdatedTestCase::createMockWithIgnoreMethods(DatetimeFactory::class);

		$questionRepository->shouldReceive('getById')
			->withArgs(static fn ($id): bool => $id->equals($questionId))
			->once()
			->andReturn($question);
		$datetimeFactory->shouldReceive('createNow')
			->once()
			->andReturn($responseAt);
		$entityManager->shouldReceive('flush')
			->once();

		$facade = new StockAiAnalysisFollowUpQuestionFacade(
			$runRepository,
			$questionRepository,
			$promptGenerator,
			$entityManager,
			$datetimeFactory,
		);
		$facade->processManualResponse($questionId->toString(), 'Manual answer');

		self::assertSame('Manual answer', $question->getRawResponse());
		self::assertSame($responseAt, $question->getUpdatedAt());
		self::assertNull($run->getRawResponse());
	}

}
