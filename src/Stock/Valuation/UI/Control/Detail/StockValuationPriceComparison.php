<?php

declare(strict_types = 1);

namespace App\Stock\Valuation\UI\Control\Detail;

use App\Asset\Price\AssetPrice;
use App\Currency\CurrencyEnum;

final class StockValuationPriceComparison
{

	/** @var list<array{label: string, value: float, currency: CurrencyEnum, difference: float|null}> */
	private array $rows = [];

	private float $extent = 0.0;

	public function __construct(private readonly AssetPrice $market)
	{
	}

	public function add(string $label, float|null $value, CurrencyEnum|null $currency): void
	{
		if ($value === null || $value <= 0 || !is_finite($value) || $currency === null) {
			return;
		}

		$difference = $this->difference($value, $currency);
		$this->rows[] = [
			'label' => $label,
			'value' => $value,
			'currency' => $currency,
			'difference' => $difference,
		];

		if ($difference !== null) {
			$this->extent = max($this->extent, abs($difference));
		}
	}

	public function difference(float $value, CurrencyEnum $currency): float|null
	{
		$base = $this->market->getPrice();
		if ($base <= 0 || !is_finite($base) || $currency !== $this->market->getCurrency()) {
			return null;
		}

		return ($value - $base) / $base * 100;
	}

	/** @return list<array{label: string, value: float, currency: CurrencyEnum, difference: float|null}> */
	public function getRows(): array
	{
		return $this->rows;
	}

	/**
	 * The market sits at the center, with padding for the two outer markers.
	 */
	public function getOffset(float $difference): float
	{
		return $this->extent > 0 ? 46 * $difference / $this->extent : 0.0;
	}

}
