<?php

declare(strict_types = 1);

namespace App\Mcp\Tool;

use App\Admin\CurrentAppAdminGetter;
use App\Asset\Api\PortfolioAmountsSerializer;
use App\Asset\Price\SummaryPrice;
use App\Asset\Price\SummaryPriceService;
use App\Crypto\Asset\CryptoAsset;
use App\Crypto\Position\CryptoPosition;
use App\Crypto\Position\CryptoPositionRepository;
use App\Currency\CurrencyEnum;
use App\Mcp\Support\McpInvalidInputException;
use App\Portu\Position\PortuPosition;
use App\Portu\Position\PortuPositionRepository;
use App\Stock\Asset\StockAsset;
use App\Stock\Position\StockPosition;
use App\Stock\Position\StockPositionRepository;
use App\Utils\TypeValidator;
use Doctrine\ORM\NoResultException;
use Mistrfilda\Datetime\DatetimeFactory;
use const DATE_ATOM;

class AssetsOverviewTool
{

	public function __construct(
		private readonly CurrentAppAdminGetter $currentUser,
		private readonly StockPositionRepository $stocks,
		private readonly CryptoPositionRepository $crypto,
		private readonly PortuPositionRepository $portu,
		private readonly SummaryPriceService $prices,
		private readonly PortfolioAmountsSerializer $amounts,
		private readonly DatetimeFactory $clock,
	)
	{
	}

	/** @return array<string, mixed> */
	public function execute(): array
	{
		$owner = $this->currentUser->getAppAdmin();
		$groups = [
			'stocks' => $this->stocks->findAllOpenedForAppAdmin($owner),
			'crypto' => $this->crypto->findAllOpenedForAppAdmin($owner),
			'portu' => $this->portu->findAllOpenedForAppAdmin($owner),
		];
		$currency = CurrencyEnum::CZK;
		$totalInvested = new SummaryPrice($currency);
		$totalCurrent = new SummaryPrice($currency);
		$assets = [];
		try {
			foreach ($groups as $type => $positions) {
				$oldest = $this->oldestValueAt($positions);
				$invested = $this->prices->getSummaryPriceForTotalInvestedAmountInBrokerCurrency($currency, $positions);
				$current = $this->prices->getSummaryPriceForPositions($currency, $positions);
				$totalInvested->addSummaryPrice($invested);
				$totalCurrent->addSummaryPrice($current);
				$assets[$type] = $this->amounts->serialize($invested, $current) + ['oldestValueAt' => $oldest];
			}
		} catch (NoResultException) {
			throw new McpInvalidInputException('Required exchange rate data is unavailable.');
		}

		$total = $totalCurrent->getPrice();
		foreach ($assets as $type => $amounts) {
			$value = TypeValidator::validateFloat($amounts['currentValue']);
			$assets[$type]['weightPercent'] = $total > 0 ? round($value / $total * 100, 2) : 0.0;
		}

		return [
			'generatedAt' => $this->clock->createNow()->format(DATE_ATOM),
			'currency' => $currency->value,
			'total' => $this->amounts->serialize($totalInvested, $totalCurrent),
			...$assets,
		];
	}

	/** @param array<StockPosition|CryptoPosition|PortuPosition> $positions */
	private function oldestValueAt(array $positions): string|null
	{
		$dates = [];
		foreach ($positions as $position) {
			if ($position instanceof PortuPosition) {
				$dates[] = $position->getUpdatedAt();
				continue;
			}

			$asset = $position->getAsset();
			assert($asset instanceof StockAsset || $asset instanceof CryptoAsset);
			$quote = $asset->getAssetCurrentPrice();
			if ($quote->getPrice() <= 0 || $quote->getCurrency() !== $asset->getCurrency()) {
				throw new McpInvalidInputException(sprintf('Missing valid price for %s.', $asset->getTicker()));
			}

			$dates[] = $asset->getPriceDownloadedAt();
		}

		return $dates === [] || in_array(null, $dates, true) ? null : min($dates)?->format(DATE_ATOM);
	}

}
