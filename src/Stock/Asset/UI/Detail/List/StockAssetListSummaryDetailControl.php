<?php

declare(strict_types = 1);

namespace App\Stock\Asset\UI\Detail\List;

use App\Stock\Asset\StockAssetDetailDTO;
use App\Stock\Asset\StockAssetRepository;
use App\Stock\Dividend\UI\Detail\StockDividendDetailControl;
use App\Stock\Dividend\UI\StockAssetDividendDetailService;
use App\Stock\Position\StockPositionFacade;
use App\UI\Base\BaseControl;
use App\UI\Filter\RuleOfThreeFilter;
use Mistrfilda\Datetime\DatetimeFactory;
use Ramsey\Uuid\UuidInterface;

class StockAssetListSummaryDetailControl extends BaseControl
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

		$stockAssetsPositionDTOs = [];
		$dividendYields = [];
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

			$stockAssetsPositionDTOs[] = $detailDTO;
			$dividend = $this->stockAssetDividendDetailService->getMarketDetailDTOFromDate(
				$asset,
				$lastDaysDividendFrom,
			)->getDividendsSummaryPriceWithTax()->getPrice();
			$current = $asset->getAssetCurrentPrice()->getPrice();
			$average = $detailDTO->getAveragePurchasePrice();
			$dividendYields[$asset->getId()->toString()] = [
				'current' => $current > 0 ? RuleOfThreeFilter::getPercentage($dividend, $current) : 0.0,
				'onCost' => $average > 0 ? RuleOfThreeFilter::getPercentage($dividend, $average) : 0.0,
			];
			$totalInvestedAmountInCzk += $detailDTO->getCurrentPriceInCzk()->getPrice();
		}

		$template = $this->createTemplate(StockAssetListSummaryDetailControlTemplate::class);
		assert($template instanceof StockAssetListSummaryDetailControlTemplate);

		$sortedStockAssetsPositionsDTOs = $stockAssetsPositionDTOs;
		usort($sortedStockAssetsPositionsDTOs, static function (StockAssetDetailDTO $a, StockAssetDetailDTO $b): int {
			if ($a->getCurrentPriceInCzk()->getPrice() > $b->getCurrentPriceInCzk()->getPrice()) {
				return -1;
			}

			return 1;
		});

		$template->fields = [
			'Společnost',
			'Burza',
			'Cena za akcii',
			'Počet akcií',
			'Celková hodnota v CZK',
			'Váha v akciovém portfoliu',
			'Dividendy za 365 dní / dnešní cena',
			'Dividendy za 365 dní / nákupní cena',
			'Zisk v měně brokera v %',
			'Zisk v měně brokera jako částka',
		];
		$template->dividendHeatmap = new DividendYieldHeatmap($dividendYields);
		$template->totalInvestedAmountInCzk = $totalInvestedAmountInCzk;
		$template->sortedStockAssetsPositionsDTOs = $sortedStockAssetsPositionsDTOs;
		$template->setFile(__DIR__ . '/templates/StockAssetListSummaryDetailControl.latte');
		$template->render();
	}

}
