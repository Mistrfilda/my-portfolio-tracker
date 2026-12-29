<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis\UI;

use App\Stock\AiAnalysis\StockAiAnalysisRunRepository;
use App\Stock\AiAnalysis\StockAiAnalysisStockResultRepository;
use App\UI\Control\Datagrid\Datagrid;
use App\UI\Control\Datagrid\DatagridFactory;

class StockAiAnalysisGridFactory
{

	public function __construct(
		private DatagridFactory $datagridFactory,
		private StockAiAnalysisRunRepository $stockAiAnalysisRunRepository,
		private StockAiAnalysisStockResultRepository $stockAiAnalysisStockResultRepository,
	)
	{
	}

	public function create(): Datagrid
	{
		$grid = $this->datagridFactory->create(new StockAiAnalysisDataSource(
			$this->stockAiAnalysisRunRepository,
			$this->stockAiAnalysisStockResultRepository,
		));
		$grid->setTemplateFile(__DIR__ . '/templates/analysisGrid.latte');
		$grid->setLimit(10);
		$grid->addColumnDatetime('processedAt', 'Zpracováno')->setSortable();
		$grid->addColumnDatetime('createdAt', 'Vytvořeno')->setSortable();
		$grid->addFilterSelect(
			'scope',
			'Typ analýzy',
			'scope',
			['portfolio' => 'Portfolio', 'stock' => 'Akcie', 'pending' => 'Čekající'],
			"CASE WHEN stockAiAnalysisRun.processedAt IS NULL THEN 'pending'
				WHEN stockAiAnalysisRun.stockTicker IS NOT NULL THEN 'stock' ELSE 'portfolio' END",
		);
		$grid->addFilterText(
			'search',
			'Název nebo ticker',
			'search',
			"CONCAT(COALESCE(stockAiAnalysisRun.stockName, ''), ' ', COALESCE(stockAiAnalysisRun.stockTicker, ''))",
		);

		return $grid;
	}

}
