<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis;

use App\Admin\AppAdmin;
use App\Doctrine\BaseRepository;
use App\Stock\Asset\StockAsset;
use App\Utils\TypeValidator;
use Doctrine\ORM\QueryBuilder;
use Ramsey\Uuid\UuidInterface;

/**
 * @extends BaseRepository<StockAiAnalysisStockResult>
 */
class StockAiAnalysisStockResultRepository extends BaseRepository
{

	/**
	 * @return array<StockAiAnalysisStockResult>
	 */
	public function findLatestForStockAsset(
		StockAsset $stockAsset,
		int $limit = 5,
		AppAdmin|null $appAdmin = null,
	): array
	{
		$qb = $this->createQueryBuilder($appAdmin);
		$qb->andWhere($qb->expr()->eq('stockAiAnalysisStockResult.stockAsset', ':stockAsset'));
		$qb->setParameter('stockAsset', $stockAsset);
		$qb->orderBy('run.createdAt', 'DESC');
		$qb->setMaxResults($limit);
		return $qb->getQuery()->getResult();
	}

	public function createQueryBuilder(AppAdmin|null $appAdmin = null): QueryBuilder
	{
		$qb = $this->doctrineRepository->createQueryBuilder('stockAiAnalysisStockResult');
		$qb->innerJoin('stockAiAnalysisStockResult.stockAiAnalysisRun', 'run');
		$this->addAppAdminToQueryBuilder($qb, 'run', $appAdmin ?? $this->currentAppAdminGetter->getAppAdmin());
		return $qb;
	}

	/**
	 * @param list<string> $runIds
	 * @return list<array{runId: string, action: StockAiAnalysisActionSuggestionEnum|null, reason: string}>
	 */
	public function findPreviewRows(array $runIds): array
	{
		if ($runIds === []) {
			return [];
		}

		$qb = $this->createQueryBuilder();
		$qb->select(
			'run.id AS runId',
			'stockAiAnalysisStockResult.actionSuggestion AS action',
			"CASE WHEN stockAiAnalysisStockResult.type = :single THEN COALESCE(
				stockAiAnalysisStockResult.reasoning, stockAiAnalysisStockResult.aiOpinion,
				stockAiAnalysisStockResult.conclusion, ''
			) ELSE '' END AS reason",
		);
		$qb->andWhere('run.id IN (:runIds)');
		$qb->setParameter('runIds', $runIds);
		$qb->setParameter('single', StockAiAnalysisResultTypeEnum::SINGLE_STOCK);

		$rows = [];
		foreach ($qb->getQuery()->getArrayResult() as $item) {
			$row = TypeValidator::validateArray($item);
			$rows[] = [
				'runId' => TypeValidator::validateInstanceOf($row['runId'], UuidInterface::class)->toString(),
				'action' => $row['action'] === null
					? null
					: TypeValidator::validateInstanceOf($row['action'], StockAiAnalysisActionSuggestionEnum::class),
				'reason' => TypeValidator::validateString($row['reason']),
			];
		}

		return $rows;
	}

}
