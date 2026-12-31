<?php

declare(strict_types = 1);

namespace App\Stock\Asset\Api;

use App\Admin\AppAdmin;
use App\Asset\Price\AssetPrice;
use App\Currency\CurrencyEnum;
use App\Stock\AiAnalysis\StockAiAnalysisStockResultRepository;
use App\Stock\Asset\StockAsset;
use App\Stock\Asset\StockAssetRepository;
use App\Stock\Asset\Watchlist\StockAssetWatchlistRepository;
use App\Stock\Asset\Watchlist\UI\StockAssetWatchlistQuotes;
use App\Stock\Dividend\Api\StockDividendSerializer;
use App\Stock\Dividend\Record\StockAssetDividendRecordRepository;
use App\Stock\Dividend\Safety\StockDividendSafetyScoreProvider;
use App\Stock\Dividend\StockAssetDividend;
use App\Stock\Dividend\StockAssetDividendRepository;
use App\Stock\Position\StockPositionRepository;
use App\Stock\Price\StockAssetPriceRecordRepository;
use App\Stock\Valuation\MarginOfSafety\StockValuationMarginOfSafetyProvider;
use App\Stock\Valuation\Model\Consensus\StockValuationModelConsensusProvider;
use App\Stock\Valuation\Model\StockValuationModelResponse;
use App\Stock\Valuation\StockValuationFacade;
use App\Stock\Valuation\StockValuationPriceProvider;
use App\Stock\Valuation\StockValuationTypeEnum;
use Mistrfilda\Datetime\DatetimeFactory;
use const DATE_ATOM;

final readonly class StockResearchProvider
{

	public function __construct(
		private StockAssetRepository $assets,
		private StockAssetWatchlistRepository $watchlist,
		private StockPositionRepository $positions,
		private StockAssetPriceRecordRepository $history,
		private StockAssetDividendRepository $dividends,
		private StockDividendSerializer $dividendSerializer,
		private StockAssetDividendRecordRepository $records,
		private StockValuationFacade $valuations,
		private StockValuationModelConsensusProvider $consensus,
		private StockValuationPriceProvider $prices,
		private StockValuationMarginOfSafetyProvider $margins,
		private StockDividendSafetyScoreProvider $safety,
		private StockAiAnalysisStockResultRepository $analyses,
		private StockAnalysisSerializer $analysisSerializer,
		private DatetimeFactory $clock,
	)
	{
	}

	/** @return array<string, mixed> */
	public function watchlist(AppAdmin $owner): array
	{
		$entries = $this->watchlist->findAllForAppAdmin($owner);
		$quotes = new StockAssetWatchlistQuotes($entries === [] ? [] : $this->assets->findAllActive());
		$items = [];
		foreach ($entries as $entry) {
			$currency = $entry->getCurrency();
			$matches = [];
			foreach ($currency === null ? CurrencyEnum::cases() : [$currency] as $marketCurrency) {
				foreach ($quotes->find($entry->getTicker(), $marketCurrency) as $match) {
					$matches[] = $this->quote($match);
				}
			}

			$items[] = [
				'id' => $entry->getId()->toString(),
				'name' => $entry->getName(),
				'ticker' => $entry->getTicker(),
				'target' => $entry->getRecommendedEntryPrice(),
				'currency' => $currency?->value,
				'quotes' => $matches,
			];
		}

		return [
			'generatedAt' => $this->clock->createNow()->format(DATE_ATOM),
			'items' => $items,
			'catalog' => array_map($this->quote(...), $this->assets->findAllWatchlist()),
		];
	}

	/** @return array<string, mixed> */
	public function valuations(AppAdmin $owner): array
	{
		$items = [];
		foreach ($this->assets->getAllActiveValuationAssets() as $stock) {
			$items[] = $this->valuation($stock, $owner, false)['valuation'];
		}

		return [
			'generatedAt' => $this->clock->createNow()->format(DATE_ATOM),
			'items' => $items,
		];
	}

	/** @return array<string, mixed> */
	public function detail(StockAsset $stock, AppAdmin $owner): array
	{
		$now = $this->clock->createNow();
		$pieces = 0;
		$purchases = [];
		foreach ($this->positions->findByAssetForAppAdmin($stock->getId(), $owner, true) as $position) {
			$pieces += $position->getOrderPiecesCount();
			$purchases[] = [
				'date' => $position->getOrderDate()->format('Y-m-d'),
				'pieces' => $position->getOrderPiecesCount(),
				'price' => $position->getPricePerPiece()->getPrice(),
			];
		}

		$currency = $stock->getAssetCurrentPrice()->getCurrency();
		$net = 0.0;
		foreach ($this->records->findByStockAsset($stock, $owner) as $record) {
			if ($record->getCurrency() !== $currency) {
				$net = null;
				break;
			}

			$net += $record->getSummaryPrice()->getPrice();
		}

		$history = [];
		foreach ($this->history->findByStockAssetSinceDate($stock, $now->deductDaysFromDatetime(365)) as $record) {
			if ($record->getCurrency() === $currency && $record->getPrice() > 0 && $record->getDate() <= $now) {
				$history[] = ['date' => $record->getDate()->format('Y-m-d'), 'price' => $record->getPrice()];
			}
		}

		return [
			'generatedAt' => $now->format(DATE_ATOM),
			'industry' => $stock->getIndustry()?->getName(),
			'isin' => $stock->getIsin(),
			'pieces' => $pieces,
			'purchases' => $purchases,
			'netDividends' => $net,
			'history' => $history,
			...$this->valuation($stock, $owner, true),
		];
	}

	/** @return array<string, mixed> */
	private function valuation(StockAsset $stock, AppAdmin $owner, bool $detail): array
	{
		$valuation = $this->valuations->getCurrentStockValuation($stock);
		$models = $this->valuations->getModelsForValuation($valuation);
		$consensus = $this->consensus->getForStockAsset($stock, $models);
		$analysts = $this->prices->getAnalyticsPriceForData(
			$valuation->getValuationDataByType(StockValuationTypeEnum::ANALYST_PRICE_TARGET_AVERAGE),
		);
		$analyses = $this->analyses->findLatestForStockAsset($stock, $detail ? 5 : 1, $owner);
		$ai = $this->prices->getAiPriceForResult($analyses[0] ?? null);
		$margin = $this->margins->getForStockAsset($stock, $consensus, $analysts, $ai);
		$dividends = $this->dividends->findByStockAsset($stock);
		$safety = $this->safety->getForData($valuation->getCurrentStockValuationData(), $dividends);

		$data = [
			'valuation' => [
				'quote' => $this->quote($stock),
				'consensus' => $this->price($consensus->getPrice()),
				'mean' => $this->price($consensus->getArithmeticMeanPrice()),
				'analysts' => $this->price($analysts),
				'ai' => $this->price($ai),
				'validModels' => $consensus->getValidModelsCount(),
				'totalModels' => $consensus->getTotalModelsCount(),
				'fairPrice' => $margin->getFairPriceEstimate()?->getPrice(),
				'marginPercent' => $margin->getMarginPercentage(),
				'status' => $margin->getStatus()->value,
				'confidence' => $margin->getConfidence()->getLabel(),
				'dividendScore' => $safety->getScore(),
				'dividendStatus' => $safety->getStatus()->getLabel(),
			],
		];

		if ($detail) {
			usort(
				$dividends,
				static fn (StockAssetDividend $a, StockAssetDividend $b): int => $b->getExDate() <=> $a->getExDate(),
			);
			$data['dividends'] = array_map($this->dividendSerializer->serialize(...), array_slice($dividends, 0, 8));
			$data['analyses'] = array_map($this->analysisSerializer->serialize(...), $analyses);
			$data['importedAt'] = $valuation->getImportedAt()?->format(DATE_ATOM);
			$data['models'] = array_map($this->model(...), $models);
			$data['valuationNotes'] = $margin->getReasons();
			$data['dividendNotes'] = array_values($safety->getReasons());
		}

		return $data;
	}

	/** @return array<string, mixed> */
	private function model(StockValuationModelResponse $model): array
	{
		return [
			'label' => $model->getLabel(),
			'purpose' => $model->getPurpose()->value,
			'availability' => $model->getAvailability()->value,
			'reason' => $model->getAvailabilityReason(),
			'description' => $model->getDescription(),
			'price' => $this->price($model->getAssetPrice()),
			'value' => $model->getCalculatedValue(),
			'unit' => $model->getValueUnit(),
		];
	}

	/** @return array<string, mixed> */
	private function quote(StockAsset $stock): array
	{
		$price = $stock->getAssetCurrentPrice();
		$pricedAt = $stock->getPriceDownloadedAt();
		return [
			'stock' => [
				'id' => $stock->getId()->toString(),
				'name' => $stock->getName(),
				'ticker' => $stock->getTicker(),
			],
			'exchange' => $stock->getExchange()->value,
			'currency' => $price->getCurrency()->value,
			'price' => $pricedAt !== null && $price->getPrice() > 0 ? $price->getPrice() : null,
			'pricedAt' => $pricedAt?->format(DATE_ATOM),
		];
	}

	/** @return array{price: float, currency: string}|null */
	private function price(AssetPrice|null $price): array|null
	{
		return $price === null ? null : ['price' => $price->getPrice(), 'currency' => $price->getCurrency()->value];
	}

}
