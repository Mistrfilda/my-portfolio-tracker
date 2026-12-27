<?php

declare(strict_types = 1);

namespace App\Stock\Valuation\Api;

use App\Currency\CurrencyConversionFacade;
use App\Currency\CurrencyEnum;
use App\Currency\MissingCurrencyPairException;
use App\Stock\Asset\Api\StockAssetSerializer;
use App\Stock\Asset\StockAssetRepository;
use App\Stock\Valuation\StockValuationFacade;
use App\Stock\Valuation\StockValuationTypeGroupEnum;
use const DATE_ATOM;

final readonly class StockFundamentalsProvider
{

	public function __construct(
		private StockAssetRepository $assets,
		private StockValuationFacade $valuations,
		private CurrencyConversionFacade $conversions,
	)
	{
	}

	/** @return array<string, mixed> */
	public function get(): array
	{
		$columns = [];
		$types = [];
		foreach (StockValuationTypeGroupEnum::getRenderableGroups() as $group) {
			foreach ($group->getTypes() as $type) {
				$types[] = $type;
				$columns[] = [
					'key' => $type->value,
					'group' => $group->format(),
					'label' => $type->format(),
					'kind' => $type->isCurrencyValue() ? 'amount' : $type->getTypeValueType()->value,
				];
			}
		}

		$companies = [];
		foreach ($this->assets->getAllActiveValuationAssets() as $asset) {
			$valuation = $this->valuations->getCurrentStockValuation($asset);
			$values = [];
			foreach ($types as $type) {
				$data = $valuation->getValuationDataByType($type);
				if ($data === null) {
					continue;
				}

				$number = $data->getFloatValue();
				$currency = $type->isCurrencyValue() ? $data->getCurrency() : null;
				$czk = null;
				if ($number !== null && $currency !== null) {
					try {
						$czk = $currency === CurrencyEnum::CZK
							? $number
							: $this->conversions->convertSimpleValue($number, $currency, CurrencyEnum::CZK);
					} catch (MissingCurrencyPairException) {
						// Keep the original value visible, without ranking it across currencies.
					}
				}

				$values[] = [
					'key' => $type->value,
					'number' => $number,
					'text' => $data->getStringValue(),
					'currency' => $currency?->value,
					'amountCzk' => $czk,
				];
			}

			$companies[] = [
				'stock' => StockAssetSerializer::reference($asset),
				'importedAt' => $valuation->getImportedAt()?->format(DATE_ATOM),
				'values' => $values,
			];
		}

		return ['columns' => $columns, 'companies' => $companies];
	}

}
