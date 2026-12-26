<?php

declare(strict_types = 1);

namespace App\Stock\Position\Api;

use App\Asset\Price\PriceDiff;
use App\Asset\Price\SummaryPrice;
use App\Stock\Position\Closed\StockClosedPositionOverview;
use App\Stock\Position\Closed\StockClosedPositionRow;
use App\Stock\Position\Closed\StockClosedPositionSale;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use const DATE_ATOM;

final class ClosedPortfolioSerializer
{

	/** @return array<string, mixed> */
	public function serialize(StockClosedPositionOverview $overview, ImmutableDateTime $now): array
	{
		$years = [];
		foreach ($overview->yearlyGains as $year => $gain) {
			$years[] = ['year' => $year, 'gain' => $gain];
		}

		return [
			'generatedAt' => $now->format(DATE_ATOM),
			'year' => $overview->year,
			'rates' => $overview->historical ? 'historical' : 'closing',
			'totals' => $this->amounts(
				$overview->cost,
				$overview->proceeds,
				$overview->salesGain,
				$overview->dividends,
				$overview->result,
			),
			'yearlyGains' => $years,
			'items' => array_map($this->row(...), $overview->rows),
		];
	}

	/** @return array<string, mixed> */
	private function row(StockClosedPositionRow $row): array
	{
		$stock = $row->holding->getStockAsset();
		return [
			'stock' => [
				'id' => $stock->getId()->toString(),
				'name' => $stock->getName(),
				'ticker' => $stock->getTicker(),
			],
			'currency' => $stock->getCurrency()->value,
			'pieces' => $row->pieces,
			'lastSale' => $row->lastSale->format('Y-m-d'),
			'totals' => $this->amounts(
				$row->costInCzk,
				$row->proceedsInCzk,
				$row->gainInCzk,
				$row->dividendsInCzk,
				$row->result,
			),
			'sales' => array_map($this->sale(...), $row->sales),
		];
	}

	/** @return array<string, mixed> */
	private function sale(StockClosedPositionSale $sale): array
	{
		$position = $sale->position;
		$broker = $position->getBrokerAccount();
		$cost = $position->getTotalInvestedAmountInBrokerCurrency();
		return [
			'id' => $sale->close->getId()->toString(),
			'purchaseDate' => $position->getOrderDate()->format('Y-m-d'),
			'saleDate' => $sale->close->getDate()->format('Y-m-d'),
			'holdingDays' => $sale->getHoldingDays(),
			'pieces' => $position->getOrderPiecesCount(),
			'purchasePrice' => $position->getPricePerPiece()->getPrice(),
			'salePrice' => $sale->close->getClosePricePerPiece()->getPrice(),
			'broker' => $broker !== null && $broker->getAppAdmin()->getId()->equals($position->getAppAdmin()->getId())
				? $broker->getDisplayLabel()
				: null,
			'brokerCurrency' => $cost->getCurrency()->value,
			'brokerCost' => $cost->getPrice(),
			'brokerProceeds' => $sale->close->getTotalCloseAmountInBrokerCurrency()->getPrice(),
			'costCzk' => $sale->costInCzk->getPrice(),
			'proceedsCzk' => $sale->proceedsInCzk->getPrice(),
			'gainCzk' => $sale->getGainInCzk(),
		];
	}

	/** @return array<string, float|null> */
	private function amounts(
		SummaryPrice $cost,
		SummaryPrice $proceeds,
		PriceDiff $gain,
		SummaryPrice $dividends,
		PriceDiff $result,
	): array
	{
		return [
			'cost' => $cost->getPrice(),
			'proceeds' => $proceeds->getPrice(),
			'gain' => $gain->getPriceDifference(),
			'dividends' => $dividends->getPrice(),
			'result' => $result->getPriceDifference(),
			'returnPercent' => $cost->getPrice() > 0 ? $result->getPercentageDifference() : null,
		];
	}

}
