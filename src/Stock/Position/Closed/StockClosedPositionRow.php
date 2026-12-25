<?php

declare(strict_types = 1);

namespace App\Stock\Position\Closed;

use App\Asset\Price\PriceDiff;
use App\Asset\Price\SummaryPrice;
use App\Asset\Price\SummaryPriceService;
use App\Currency\CurrencyEnum;
use Mistrfilda\Datetime\Types\ImmutableDateTime;

final readonly class StockClosedPositionRow
{

	public int $pieces;

	public ImmutableDateTime $lastSale;

	public SummaryPrice $cost;

	public SummaryPrice $proceeds;

	public PriceDiff $gain;

	public SummaryPrice $brokerCost;

	public SummaryPrice $brokerProceeds;

	public PriceDiff $brokerGain;

	public SummaryPrice $costInCzk;

	public SummaryPrice $proceedsInCzk;

	public PriceDiff $gainInCzk;

	public PriceDiff $result;

	/**
	 * @param non-empty-list<StockClosedPositionSale> $sales
	 */
	public function __construct(
		public StockAssetClossedPositionDTO $holding,
		public array $sales,
		public SummaryPrice $dividendsInCzk,
		bool $includeDividends,
		SummaryPriceService $prices,
	)
	{
		$this->cost = new SummaryPrice($holding->getStockAsset()->getCurrency());
		$this->proceeds = new SummaryPrice($this->cost->getCurrency());
		$this->brokerCost = new SummaryPrice($holding->getTotalInvestedAmountInBrokerCurrency()->getCurrency());
		$this->brokerProceeds = new SummaryPrice($this->brokerCost->getCurrency());
		$this->costInCzk = new SummaryPrice(CurrencyEnum::CZK);
		$this->proceedsInCzk = new SummaryPrice(CurrencyEnum::CZK);

		$pieces = 0;
		$lastSale = $sales[0]->close->getDate();
		foreach ($sales as $sale) {
			$pieces += $sale->position->getOrderPiecesCount();
			$lastSale = max($lastSale, $sale->close->getDate());
			$this->cost->addAssetPrice($sale->position->getTotalInvestedAmount());
			$this->proceeds->addAssetPrice($sale->proceeds);
			$this->brokerCost->addAssetPrice($sale->position->getTotalInvestedAmountInBrokerCurrency());
			$this->brokerProceeds->addAssetPrice($sale->close->getTotalCloseAmountInBrokerCurrency());
			$this->costInCzk->addAssetPrice($sale->costInCzk);
			$this->proceedsInCzk->addAssetPrice($sale->proceedsInCzk);
		}

		$this->pieces = $pieces;
		$this->lastSale = $lastSale;
		$this->gain = $prices->getSummaryPriceDiff($this->proceeds, $this->cost);
		$this->brokerGain = $prices->getSummaryPriceDiff($this->brokerProceeds, $this->brokerCost);
		$this->gainInCzk = $prices->getSummaryPriceDiff($this->proceedsInCzk, $this->costInCzk);

		$total = clone $this->proceedsInCzk;
		if ($includeDividends) {
			$total->addSummaryPrice($dividendsInCzk);
		}

		$this->result = $prices->getSummaryPriceDiff($total, $this->costInCzk);
	}

	public function getAveragePurchasePrice(): float
	{
		return $this->pieces > 0 ? $this->cost->getPrice() / $this->pieces : 0.0;
	}

	public function getReturnPercentage(): float|null
	{
		return $this->costInCzk->getPrice() > 0 ? $this->result->getPercentageDifference() : null;
	}

}
