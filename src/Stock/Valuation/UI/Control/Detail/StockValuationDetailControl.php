<?php

declare(strict_types = 1);

namespace App\Stock\Valuation\UI\Control\Detail;

use App\Stock\AiAnalysis\StockAiAnalysisStockResultRepository;
use App\Stock\Asset\StockAssetRepository;
use App\Stock\Valuation\Comparison\Industry\StockIndustryComparisonFacade;
use App\Stock\Valuation\Data\StockValuationDataRepository;
use App\Stock\Valuation\Model\Consensus\StockValuationModelConsensusProvider;
use App\Stock\Valuation\Model\StockValuationModelPurpose;
use App\Stock\Valuation\StockValuationFacade;
use App\Stock\Valuation\StockValuationTypeEnum;
use App\UI\Base\BaseControl;
use Ramsey\Uuid\UuidInterface;

class StockValuationDetailControl extends BaseControl
{

	public function __construct(
		private UuidInterface $stockAssetId,
		private StockValuationFacade $stockValuationFacade,
		private StockValuationModelConsensusProvider $stockValuationModelConsensusProvider,
		private StockAssetRepository $stockAssetRepository,
		private StockValuationDataRepository $stockValuationDataRepository,
		private StockIndustryComparisonFacade $stockIndustryComparisonFacade,
		private StockAiAnalysisStockResultRepository $stockAiAnalysisStockResultRepository,
	)
	{
	}

	public function render(): void
	{
		$template = $this->createTemplate(StockValuationDetailControlTemplate::class);
		assert($template instanceof StockValuationDetailControlTemplate);

		$stockAsset = $this->stockAssetRepository->getById($this->stockAssetId);
		$template->stockAsset = $stockAsset;
		$stockValuation = $this->stockValuationFacade->getStockValuation($stockAsset->getId());
		$template->stockValuation = $stockValuation;
		foreach ($stockValuation->getCurrentStockValuationData() as $data) {
			$template->dataByGroup[$data->getTypeGroup()->value][] = $data;
		}

		$modelResponses = $this->stockValuationFacade->getModelsForValuation($stockValuation);
		$template->stockValuationModelResponses = $modelResponses;
		$analystPrices = $this->stockValuationDataRepository->findTypesLatestForStockAsset(
			$stockAsset,
			[StockValuationTypeEnum::ANALYST_PRICE_TARGET_AVERAGE],
		);

		$aiResults = $this->stockAiAnalysisStockResultRepository->findLatestForStockAsset($stockAsset, 1);
		$template->aiResult = count($aiResults) > 0 ? $aiResults[0] : null;
		$template->modelConsensus = $this->stockValuationModelConsensusProvider->getForStockAsset(
			$stockAsset,
			$modelResponses,
		);

		$comparison = new StockValuationPriceComparison($stockAsset->getAssetCurrentPrice());
		$consensus = $template->modelConsensus->getPrice();
		$mean = $template->modelConsensus->getArithmeticMeanPrice();
		$comparison->add('Konsenzus', $consensus?->getPrice(), $consensus?->getCurrency());
		$comparison->add('Průměr modelů', $mean?->getPrice(), $mean?->getCurrency());
		foreach ($analystPrices as $analystPrice) {
			$comparison->add('Analytici', $analystPrice->getFloatValue(), $analystPrice->getCurrency());
		}

		$comparison->add(
			'Odhad AI',
			$template->aiResult?->getFairPrice(),
			$template->aiResult?->getFairPriceCurrency(),
		);
		foreach ($modelResponses as $response) {
			if ($response->isCalculated() && $response->getPurpose() === StockValuationModelPurpose::PRICE) {
				$value = $response->getAssetPrice();
				$comparison->add($response->getLabel(), $value?->getPrice(), $value?->getCurrency());
			}
		}

		$template->comparison = $comparison;
		$template->stockIndustryComparison = $this->stockIndustryComparisonFacade->getComparison($stockValuation);
		$template->setFile(__DIR__ . '/StockValuationDetailControl.latte');
		$template->render();

	}

}
