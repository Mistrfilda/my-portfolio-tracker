<?php

declare(strict_types = 1);

namespace App\Stock\Broker;

use App\Stock\Asset\StockAssetDetailDTO;

final class StockBrokerAllocation
{

	/** @var array<string, array{broker: string, valueCzk: float, positionsCount: int}> */
	private array $totals = [];

	/** @var array<string, true> */
	private array $usedLabels = ['Unassigned' => true];

	/** @return list<string> */
	public function addStockDetail(StockAssetDetailDTO $detail): array
	{
		$lots = [];
		foreach ($detail->getPositions() as $positionDetail) {
			$position = $positionDetail->getStockPosition();
			$account = $position->getBrokerAccount();
			$lots[] = [
				'id' => $account?->getId()->toString(),
				'label' => $account?->getDisplayLabel(),
				'pieces' => $position->getOrderPiecesCount(),
			];
		}

		return $this->addHolding($detail->getCurrentPriceInCzk()->getPrice(), $lots);
	}

	/**
	 * Split one stock's market value across its accounts, counting each account once per stock.
	 *
	 * @param list<array{id: string|null, label: string|null, pieces: int}> $lots
	 * @return list<string> Assigned accounts ordered by decreasing number of shares.
	 */
	public function addHolding(float $valueCzk, array $lots): array
	{
		$pieces = [];
		$labels = [];
		foreach ($lots as $lot) {
			$id = $lot['id'] ?? '';
			$pieces[$id] = ($pieces[$id] ?? 0) + $lot['pieces'];
			$labels[$id] = $lot['label'];
		}

		$totalPieces = array_sum($pieces);
		if ($totalPieces === 0) {
			$pieces = ['' => 1];
			$totalPieces = 1;
		}

		arsort($pieces);
		$brokers = [];
		foreach ($pieces as $id => $count) {
			$this->totals[$id] ??= [
				'broker' => $this->resolveLabel($id, $labels[$id] ?? null),
				'valueCzk' => 0.0,
				'positionsCount' => 0,
			];
			$this->totals[$id]['valueCzk'] += $valueCzk * $count / $totalPieces;
			$this->totals[$id]['positionsCount']++;
			if ($id !== '') {
				$brokers[] = $this->totals[$id]['broker'];
			}
		}

		return $brokers;
	}

	/** @return array<string, array{broker: string, valueCzk: float, positionsCount: int}> */
	public function getTotals(): array
	{
		return $this->totals;
	}

	/** @return array<string, float> */
	public function getPercentages(float $portfolioValueCzk): array
	{
		$percentages = [];
		foreach ($this->totals as $total) {
			$percentages[$total['broker']] = $portfolioValueCzk > 0.0
				? round($total['valueCzk'] / $portfolioValueCzk * 100, 2)
				: 0.0;
		}

		arsort($percentages);
		return $percentages;
	}

	private function resolveLabel(string $id, string|null $label): string
	{
		if ($id === '') {
			return 'Unassigned';
		}

		$label ??= $id;
		if (isset($this->usedLabels[$label])) {
			$label = sprintf('%s [%s]', $label, $id);
		}

		$this->usedLabels[$label] = true;
		return $label;
	}

}
