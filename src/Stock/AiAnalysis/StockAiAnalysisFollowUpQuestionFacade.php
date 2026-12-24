<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis;

use App\Doctrine\NoEntityFoundException;
use App\Utils\TypeValidator;
use Doctrine\ORM\EntityManagerInterface;
use Mistrfilda\Datetime\DatetimeFactory;
use Ramsey\Uuid\Uuid;

class StockAiAnalysisFollowUpQuestionFacade
{

	public function __construct(
		private StockAiAnalysisRunRepository $stockAiAnalysisRunRepository,
		private StockAiAnalysisFollowUpQuestionRepository $stockAiAnalysisFollowUpQuestionRepository,
		private StockAiAnalysisFollowUpPromptGenerator $stockAiAnalysisFollowUpPromptGenerator,
		private EntityManagerInterface $entityManager,
		private DatetimeFactory $datetimeFactory,
	)
	{
	}

	public function createQuestion(string $runId, string $question): StockAiAnalysisFollowUpQuestion
	{
		$question = TypeValidator::validateString($question);
		$run = $this->stockAiAnalysisRunRepository->getById(Uuid::fromString($runId));
		$generatedPrompt = $this->stockAiAnalysisFollowUpPromptGenerator->generate($run, $question);
		$followUpQuestion = new StockAiAnalysisFollowUpQuestion(
			$run,
			$question,
			$generatedPrompt,
			$this->datetimeFactory->createNow(),
		);

		$this->entityManager->persist($followUpQuestion);
		$this->entityManager->flush();

		return $followUpQuestion;
	}

	public function getQuestion(string $questionId): StockAiAnalysisFollowUpQuestion
	{
		return $this->stockAiAnalysisFollowUpQuestionRepository->getById(Uuid::fromString($questionId));
	}

	/**
	 * @return array<StockAiAnalysisFollowUpQuestion>
	 */
	public function getQuestionsForRun(StockAiAnalysisRun $run): array
	{
		return $this->stockAiAnalysisFollowUpQuestionRepository->findByRun($run);
	}

	public function processManualResponse(string $questionId, string $rawResponse, string|null $runId = null): void
	{
		$rawResponse = TypeValidator::validateString($rawResponse);
		$followUpQuestion = $this->getQuestionForRun($questionId, $runId);
		$followUpQuestion->setResponse($rawResponse, $this->datetimeFactory->createNow());

		$this->entityManager->flush();
	}

	private function getQuestionForRun(string $questionId, string|null $runId): StockAiAnalysisFollowUpQuestion
	{
		$question = $this->getQuestion($questionId);
		if ($runId !== null && !$question->getStockAiAnalysisRun()->getId()->equals(Uuid::fromString($runId))) {
			throw new NoEntityFoundException();
		}

		return $question;
	}

}
