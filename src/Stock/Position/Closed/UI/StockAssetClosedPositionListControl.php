<?php

declare(strict_types = 1);

namespace App\Stock\Position\Closed\UI;

use App\Asset\Price\SummaryPriceService;
use App\Currency\CurrencyConversionFacade;
use App\Stock\Dividend\Record\StockAssetDividendRecordRepository;
use App\Stock\Dividend\UI\Detail\StockDividendDetailControl;
use App\Stock\Dividend\UI\StockAssetDividendDetailService;
use App\Stock\Position\Closed\StockClosedPositionFacade;
use App\Stock\Position\Closed\StockClosedPositionOverview;
use App\UI\Base\BaseControl;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;

class StockAssetClosedPositionListControl extends BaseControl
{

	public function __construct(
		private readonly StockClosedPositionFacade $stockClosedPositionFacade,
		private readonly StockAssetDividendRecordRepository $dividendRecords,
		private readonly StockAssetDividendDetailService $dividendDetail,
		private readonly CurrencyConversionFacade $currencyConversion,
		private readonly SummaryPriceService $prices,
		private readonly DatetimeFactory $datetimeFactory,
	)
	{
	}

	public function render(int|null $year = null, bool $historical = false): void
	{
		$payments = $year === null ? [] : $this->dividendRecords->findCashReceivedBetweenDates(
			new ImmutableDateTime($year . '-01-01'),
			new ImmutableDateTime($year . '-12-31 23:59:59'),
		);

		$overview = new StockClosedPositionOverview(
			$this->stockClosedPositionFacade->getAllStockClosedPositions(),
			$year,
			$historical,
			$payments,
			$this->currencyConversion,
			$this->prices,
		);

		$from = $this->datetimeFactory->createNow()->deductDaysFromDatetime(StockDividendDetailControl::DAYS_SINCE);
		$marketDividends = [];
		foreach ($overview->rows as $row) {
			$asset = $row->holding->getStockAsset();
			$marketDividends[$asset->getId()->toString()] = $this->dividendDetail
				->getMarketDetailDTOFromDate($asset, $from)->getDividendsSummaryPriceWithTax();
		}

		$template = $this->createTemplate(StockAssetClosedPositionListControlTemplate::class);
		assert($template instanceof StockAssetClosedPositionListControlTemplate);
		$template->overview = $overview;
		$template->marketDividends = $marketDividends;
		$template->setFile(__DIR__ . '/StockAssetClosedPositionListControl.latte');
		$template->render();
	}

}
