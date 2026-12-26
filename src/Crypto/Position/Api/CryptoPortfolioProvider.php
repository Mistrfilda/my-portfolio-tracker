<?php

declare(strict_types = 1);

namespace App\Crypto\Position\Api;

use App\Admin\AppAdmin;
use App\Asset\Api\PortfolioAmountsSerializer;
use App\Asset\Price\AssetPrice;
use App\Asset\Price\SummaryPrice;
use App\Asset\Price\SummaryPriceService;
use App\Crypto\Asset\CryptoAsset;
use App\Crypto\Asset\CryptoAssetRepository;
use App\Crypto\Position\CryptoPosition;
use App\Crypto\Position\CryptoPositionRepository;
use App\Crypto\Price\CryptoAssetPriceRecordRepository;
use App\Currency\CurrencyConversionFacade;
use App\Currency\CurrencyEnum;
use Mistrfilda\Datetime\DatetimeFactory;
use const DATE_ATOM;

final readonly class CryptoPortfolioProvider
{

	public function __construct(
		private CryptoAssetRepository $assets,
		private CryptoPositionRepository $positions,
		private CryptoAssetPriceRecordRepository $records,
		private PortfolioAmountsSerializer $amounts,
		private SummaryPriceService $prices,
		private CurrencyConversionFacade $conversions,
		private DatetimeFactory $clock,
	)
	{
	}

	/** @return array<string, mixed> */
	public function open(AppAdmin $owner): array
	{
		$now = $this->clock->createNow();
		$from = $now->deductDaysFromDatetime(365);
		$positions = $this->positions->findAllOpenedForAppAdmin($owner);
		$groups = [];
		foreach ($positions as $position) {
			$groups[$position->getAsset()->getId()->toString()][] = $position;
		}

		$items = [];
		foreach ($groups as $purchases) {
			$asset = $purchases[0]->getAsset();
			assert($asset instanceof CryptoAsset);
			$currency = $asset->getCurrency();
			$quote = $asset->getAssetCurrentPrice();
			$price = $quote->getPrice() > 0 && $quote->getCurrency() === $currency ? $quote->getPrice() : null;
			$history = [];
			foreach ($this->records->findByCryptoAssetSinceDate($asset, $from) as $record) {
				if ($record->getCurrency() === $currency && $record->getPrice() > 0 && $record->getDate() <= $now) {
					$history[] = ['date' => $record->getDate()->format('Y-m-d'), 'price' => $record->getPrice()];
				}
			}

			usort(
				$purchases,
				static fn (CryptoPosition $a, CryptoPosition $b): int => $b->getOrderDate() <=> $a->getOrderDate(),
			);
			$items[] = [
				'asset' => $this->asset($asset),
				'pieces' => array_sum(
					array_map(static fn (CryptoPosition $p): float => $p->getOrderPiecesCount(), $purchases),
				),
				'price' => $price,
				'pricedAt' => $price !== null ? $asset->getPriceDownloadedAt()->format(DATE_ATOM) : null,
				'amounts' => $this->amounts->positions($purchases, $currency, brokerCost: false),
				'currentValueCzk' => $this->prices->getSummaryPriceForPositions(
					CurrencyEnum::CZK,
					$purchases,
				)->getPrice(),
				'positions' => array_map($this->purchase(...), $purchases),
				'history' => $history,
			];
		}

		usort($items, static fn (array $a, array $b): int => $b['currentValueCzk'] <=> $a['currentValueCzk']);
		return [
			'total' => $this->amounts->positions($positions, CurrencyEnum::CZK, brokerCost: true),
			'items' => $items,
		];
	}

	/** @return array<string, mixed> */
	public function closed(AppAdmin $owner, string $rates): array
	{
		$cost = new SummaryPrice(CurrencyEnum::CZK);
		$proceeds = new SummaryPrice(CurrencyEnum::CZK);
		$items = [];
		foreach ($this->assets->findWithPositionsForAppAdmin($owner, false) as $asset) {
			foreach ($this->positions->findByAssetForAppAdmin($asset->getId(), $owner, false) as $position) {
				$sale = $position->getCryptoClosedPosition();
				assert($sale !== null);
				$purchaseCzk = $this->conversions->getConvertedAssetPrice(
					$position->getTotalInvestedAmountInBrokerCurrency(),
					CurrencyEnum::CZK,
					$rates === 'historical' ? $position->getOrderDate() : $sale->getDate(),
				);
				$saleCzk = $this->conversions->getConvertedAssetPrice(
					$sale->getTotalCloseAmountInBrokerCurrency(),
					CurrencyEnum::CZK,
					$sale->getDate(),
				);
				$cost->addAssetPrice($purchaseCzk);
				$proceeds->addAssetPrice($saleCzk);
				$items[] = [
					'asset' => $this->asset($asset),
					'purchase' => $this->purchase($position),
					'saleDate' => $sale->getDate()->format('Y-m-d'),
					'salePrice' => $sale->getClosePricePerPiece()->getPrice(),
					'brokerProceeds' => $this->money($sale->getTotalCloseAmountInBrokerCurrency()),
					'amountsCzk' => $this->amounts->serialize(
						new SummaryPrice(CurrencyEnum::CZK, $purchaseCzk->getPrice()),
						new SummaryPrice(CurrencyEnum::CZK, $saleCzk->getPrice()),
					),
				];
			}
		}

		usort($items, static fn (array $a, array $b): int => $b['saleDate'] <=> $a['saleDate']);
		return [
			'rates' => $rates,
			'total' => $this->amounts->serialize($cost, $proceeds),
			'items' => $items,
		];
	}

	/** @return array<string, string> */
	private function asset(CryptoAsset $asset): array
	{
		return [
			'id' => $asset->getId()->toString(),
			'name' => $asset->getName(),
			'ticker' => $asset->getTicker(),
			'currency' => $asset->getCurrency()->value,
		];
	}

	/** @return array<string, mixed> */
	private function purchase(CryptoPosition $position): array
	{
		return [
			'id' => $position->getId()->toString(),
			'orderDate' => $position->getOrderDate()->format('Y-m-d'),
			'pieces' => $position->getOrderPiecesCount(),
			'purchasePrice' => $position->getPricePerPiece()->getPrice(),
			'brokerCost' => $this->money($position->getTotalInvestedAmountInBrokerCurrency()),
		];
	}

	/** @return array{amount: float, currency: string} */
	private function money(AssetPrice $amount): array
	{
		return ['amount' => $amount->getPrice(), 'currency' => $amount->getCurrency()->value];
	}

}
