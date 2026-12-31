<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis;

use App\Admin\AppAdmin;
use App\Doctrine\BaseRepository;
use App\Doctrine\NoEntityFoundException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\QueryBuilder;
use Ramsey\Uuid\UuidInterface;

/**
 * @extends BaseRepository<StockAiAnalysisRun>
 */
class StockAiAnalysisRunRepository extends BaseRepository
{

	public function getById(UuidInterface $id, LockMode|null $lockMode = null): StockAiAnalysisRun
	{
		return $this->getByIdForAppAdmin($id, $this->currentAppAdminGetter->getAppAdmin(), $lockMode);
	}

	public function getByIdForAppAdmin(
		UuidInterface $id,
		AppAdmin $appAdmin,
		LockMode|null $lockMode = null,
	): StockAiAnalysisRun
	{
		$qb = $this->createQueryBuilder($appAdmin);
		$qb->andWhere($qb->expr()->eq('stockAiAnalysisRun.id', ':id'));
		$qb->setParameter('id', $id);
		try {
			$query = $qb->getQuery();
			if ($lockMode !== null) {
				$query->setLockMode($lockMode);
			}

			$result = $query->getSingleResult();
			assert($result instanceof StockAiAnalysisRun);

			return $result;
		} catch (NoResultException) {
			throw new NoEntityFoundException();
		}
	}

	/**
	 * @return array<StockAiAnalysisRun>
	 */
	public function findAll(): array
	{
		return $this->createQueryBuilder()->getQuery()->getResult();
	}

	/**
	 * @return array<StockAiAnalysisRun>
	 */
	public function findLatestForAppAdmin(
		AppAdmin $appAdmin,
		string|null $type = null,
		int $limit = 5,
		int $offset = 0,
		string|null $search = null,
	): array
	{
		$qb = $this->createQueryBuilder($appAdmin);

		if ($type === 'portfolio') {
			$qb->andWhere($qb->expr()->eq('stockAiAnalysisRun.includesPortfolio', ':includesPortfolio'));
			$qb->andWhere(
				$qb->expr()->orX(
					$qb->expr()->isNull('stockAiAnalysisRun.portfolioPromptType'),
					$qb->expr()->eq('stockAiAnalysisRun.portfolioPromptType', ':portfolioPromptType'),
				),
			);
			$qb->setParameter('includesPortfolio', true);
			$qb->setParameter('portfolioPromptType', StockAiAnalysisPortfolioPromptTypeEnum::PORTFOLIO_EVALUATION);
		} elseif ($type === 'watchlist') {
			$qb->andWhere($qb->expr()->eq('stockAiAnalysisRun.includesWatchlist', ':includesWatchlist'));
			$qb->setParameter('includesWatchlist', true);
		} elseif ($type === 'market') {
			$qb->andWhere($qb->expr()->eq('stockAiAnalysisRun.includesMarketOverview', ':includesMarketOverview'));
			$qb->setParameter('includesMarketOverview', true);
		} elseif ($type === 'daily_brief') {
			$qb->andWhere($qb->expr()->eq('stockAiAnalysisRun.portfolioPromptType', ':dailyBriefType'));
			$qb->setParameter('dailyBriefType', StockAiAnalysisPortfolioPromptTypeEnum::DAILY_BRIEF);
		} elseif ($type === 'single_stock') {
			$qb->andWhere(
				$qb->expr()->orX(
					$qb->expr()->isNotNull('stockAiAnalysisRun.stockAsset'),
					$qb->expr()->isNotNull('stockAiAnalysisRun.stockTicker'),
				),
			);
		}

		if ($search !== null && trim($search) !== '') {
			$qb->distinct();
			$qb->leftJoin('stockAiAnalysisRun.results', 'company');
			$qb->leftJoin('company.stockAsset', 'asset');
			$qb->andWhere($qb->expr()->orX(
				'LOCATE(:search, stockAiAnalysisRun.stockName) > 0',
				'LOCATE(:search, stockAiAnalysisRun.stockTicker) > 0',
				'LOCATE(:search, company.stockName) > 0',
				'LOCATE(:search, company.stockTicker) > 0',
				'LOCATE(:search, asset.name) > 0',
				'LOCATE(:search, asset.ticker) > 0',
			));
			$qb->setParameter('search', trim($search));
		}

		$qb->addOrderBy('stockAiAnalysisRun.id', 'DESC');
		$qb->setFirstResult($offset);
		$qb->setMaxResults($limit);

		/** @var array<StockAiAnalysisRun> $results */
		$results = $qb->getQuery()->getResult();

		return $results;
	}

	/**
	 * @return array<StockAiAnalysisRun>
	 */
	public function findCompletedPortfolioEvaluations(): array
	{
		$qb = $this->createQueryBuilder();
		$qb->andWhere($qb->expr()->eq('stockAiAnalysisRun.analysisSchemaVersion', ':schemaVersion'));
		$qb->andWhere($qb->expr()->isNotNull('stockAiAnalysisRun.processedAt'));
		$qb->andWhere($qb->expr()->isNotNull('stockAiAnalysisRun.structuredData'));
		$qb->andWhere($qb->expr()->eq('stockAiAnalysisRun.includesPortfolio', ':includesPortfolio'));
		$qb->andWhere($qb->expr()->eq('stockAiAnalysisRun.portfolioPromptType', ':portfolioPromptType'));
		$qb->setParameter('schemaVersion', 2);
		$qb->setParameter('includesPortfolio', true);
		$qb->setParameter('portfolioPromptType', StockAiAnalysisPortfolioPromptTypeEnum::PORTFOLIO_EVALUATION);
		$qb->orderBy('stockAiAnalysisRun.processedAt', 'DESC');

		/** @var array<StockAiAnalysisRun> $results */
		$results = $qb->getQuery()->getResult();

		return $results;
	}

	public function createQueryBuilder(AppAdmin|null $appAdmin = null): QueryBuilder
	{
		$qb = $this->doctrineRepository->createQueryBuilder('stockAiAnalysisRun');
		$this->addAppAdminToQueryBuilder(
			$qb,
			'stockAiAnalysisRun',
			$appAdmin ?? $this->currentAppAdminGetter->getAppAdmin(),
		);
		$qb->orderBy('stockAiAnalysisRun.createdAt', 'DESC');
		return $qb;
	}

}
