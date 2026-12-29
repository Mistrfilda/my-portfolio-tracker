<?php

declare(strict_types = 1);

namespace App\Stock\Valuation\UI\Control\Detail;

use App\Stock\AiAnalysis\StockAiAnalysisStockResult;
use App\Stock\Asset\StockAsset;
use App\Stock\Valuation\Comparison\Industry\StockIndustryComparison;
use App\Stock\Valuation\Data\StockValuationData;
use App\Stock\Valuation\Model\Consensus\StockValuationModelConsensus;
use App\Stock\Valuation\Model\StockValuationModelResponse;
use App\Stock\Valuation\StockValuation;
use App\UI\Base\BaseControlTemplate;

class StockValuationDetailControlTemplate extends BaseControlTemplate
{

	public StockAsset $stockAsset;

	public StockAiAnalysisStockResult|null $aiResult = null;

	public StockValuation $stockValuation;

	/** @var array<string, list<StockValuationData>> */
	public array $dataByGroup = [];

	/** @var array<StockValuationModelResponse> */
	public array $stockValuationModelResponses;

	public StockValuationPriceComparison $comparison;

	public StockValuationModelConsensus $modelConsensus;

	public StockIndustryComparison $stockIndustryComparison;

}
