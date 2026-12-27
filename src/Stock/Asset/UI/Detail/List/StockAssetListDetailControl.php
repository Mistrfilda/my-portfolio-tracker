<?php

declare(strict_types = 1);

namespace App\Stock\Asset\UI\Detail\List;

use App\Stock\Asset\StockAssetRepository;
use App\Stock\Dividend\UI\Detail\StockDividendDetailControl;
use App\Stock\Dividend\UI\StockAssetDividendDetailService;
use App\Stock\Position\StockPositionFacade;
use App\UI\Base\BaseControl;
use Mistrfilda\Datetime\DatetimeFactory;
use Ramsey\Uuid\UuidInterface;

class StockAssetListDetailControl extends BaseControl
{

	/** @var array<UuidInterface> */
	private array $stockAssetIds;

	/**
	 * @param array<UuidInterface> $stockAssetsIds
	 */
	public function __construct(
		array $stockAssetsIds,
		private StockAssetListDetailControlEnum $assetDetailControlEnum,
		private readonly StockAssetRepository $stockAssetRepository,
		private readonly StockPositionFacade $stockPositionFacade,
		private readonly StockAssetDividendDetailService $stockAssetDividendDetailService,
		private readonly DatetimeFactory $datetimeFactory,
	)
	{
		$this->stockAssetIds = $stockAssetsIds;
	}

	public function render(): void
	{
		$assets = count($this->stockAssetIds) === 0
			? $this->stockAssetRepository->findWithPositionsForCurrentAppAdmin(
				$this->assetDetailControlEnum === StockAssetListDetailControlEnum::OPEN_POSITIONS,
			)
			: $this->stockAssetRepository->findByIds($this->stockAssetIds);

		$summaries = [];
		$totalInvestedAmountInCzk = 0;
		$lastDaysDividendFrom = $this->datetimeFactory->createNow()->deductDaysFromDatetime(
			StockDividendDetailControl::DAYS_SINCE,
		);
		foreach ($assets as $asset) {
			$detailDTO = $this->stockPositionFacade->getStockAssetDetailDTO(
				$asset->getId(),
				$this->assetDetailControlEnum,
			);

			if ($detailDTO->getPositions() === []) {
				continue;
			}

			$dividends = $this->stockAssetDividendDetailService->getMarketDetailDTOFromDate(
				$asset,
				$lastDaysDividendFrom,
			);
			$summaries[] = new StockPositionSummary($detailDTO, $dividends->getDividendsSummaryPriceWithTax());
			$totalInvestedAmountInCzk += $detailDTO->getCurrentPriceInCzk()->getPrice();
		}

		$template = $this->createTemplate(StockAssetListDetailControlTemplate::class);
		assert($template instanceof StockAssetListDetailControlTemplate);
		$template->summaries = $summaries;
		$template->assetDetailControlEnum = $this->assetDetailControlEnum;
		$template->totalInvestedAmountInCzk = $totalInvestedAmountInCzk;
		$template->setFile(__DIR__ . '/templates/StockAssetListDetailControl.latte');
		$template->render();
	}

}
