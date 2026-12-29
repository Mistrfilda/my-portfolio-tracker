<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis\UI;

use App\Stock\AiAnalysis\StockAiAnalysisRun;
use App\Stock\AiAnalysis\StockAiAnalysisRunRepository;
use App\Stock\AiAnalysis\StockAiAnalysisStockResultRepository;
use App\UI\Control\Datagrid\Datasource\DoctrineDataSource;
use Doctrine\Common\Collections\ArrayCollection;

final class StockAiAnalysisDataSource extends DoctrineDataSource
{

	/** @var array<string, StockAiAnalysisOverview> */
	private array $overviews = [];

	public function __construct(
		StockAiAnalysisRunRepository $runs,
		private readonly StockAiAnalysisStockResultRepository $results,
	)
	{
		parent::__construct($runs->createQueryBuilder(), true);
	}

	/** @return array<string|int, StockAiAnalysisRun> */
	public function getData(int $offset, int $limit, ArrayCollection $filters, ArrayCollection $sorts): array
	{
		/** @var array<string|int, StockAiAnalysisRun> $runs */
		$runs = parent::getData($offset, $limit, $filters, $sorts);
		$ids = [];
		foreach ($runs as $run) {
			$ids[] = $run->getId()->toString();
		}

		// Read only the fields needed for this page, without loading every company's full report.
		$actions = [];
		$reasons = [];
		foreach ($this->results->findPreviewRows($ids) as $row) {
			$id = $row['runId'];
			$actions[$id][] = $row['action'];
			if ($row['reason'] !== '') {
				$reasons[$id] = $row['reason'];
			}
		}

		foreach ($runs as $run) {
			$id = $run->getId()->toString();
			$this->overviews[$id] = new StockAiAnalysisOverview($run, $actions[$id] ?? [], $reasons[$id] ?? null);
		}

		return $runs;
	}

	public function getOverview(StockAiAnalysisRun $run): StockAiAnalysisOverview
	{
		return $this->overviews[$run->getId()->toString()];
	}

}
