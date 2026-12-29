<?php

declare(strict_types = 1);

namespace App\Stock\Dividend\UI\Detail;

use App\Stock\Asset\StockAssetDetailDTO;
use App\Stock\Dividend\Record\UI\StockAssetDividendRecordGridFactory;
use App\Stock\Dividend\Safety\StockDividendSafetyScoreProvider;
use App\Stock\Dividend\UI\StockAssetDividendDetailDTO;
use App\Stock\Dividend\UI\StockAssetDividendDetailService;
use App\UI\Base\BaseControl;
use App\UI\Control\Datagrid\Datagrid;
use Mistrfilda\Datetime\DatetimeFactory;
use Ramsey\Uuid\UuidInterface;

class StockDividendDetailControl extends BaseControl
{

	public const DAYS_SINCE = 365;

	public function __construct(
		private UuidInterface $stockAssetId,
		private StockAssetDividendRecordGridFactory $stockAssetDividendRecordGridFactory,
		private StockAssetDividendDetailService $stockAssetDividendDetailService,
		private StockDividendSafetyScoreProvider $stockDividendSafetyScoreProvider,
		private DatetimeFactory $datetimeFactory,
	)
	{
	}

	public function render(StockAssetDetailDTO $position, StockAssetDividendDetailDTO $total): void
	{
		$template = $this->createTemplate(StockDividendDetailControlTemplate::class);
		assert($template instanceof StockDividendDetailControlTemplate);

		$stockAsset = $position->getStockAsset();
		$now = $this->datetimeFactory->createNow();
		$year = $now->getYear();
		$lastYear = $year - 1;
		$template->periods = [
			'Posledních 365 dní' => $this->stockAssetDividendDetailService->getDetailDTOFromDate(
				$stockAsset,
				$now->deductDaysFromDatetime(self::DAYS_SINCE),
			),
			'Letos · ' . $year => $this->stockAssetDividendDetailService->getDetailDTOFromDate(
				$stockAsset,
				$now->setDate($year, 1, 1),
			),
			'Loni · ' . $lastYear => $this->stockAssetDividendDetailService->getDetailDTOForYear(
				$stockAsset,
				$lastYear,
			),
		];
		$template->periodHeaders = ['365 dní', (string) $year, (string) $lastYear];
		$template->total = $total;
		$template->position = $position;
		$template->currentPrice = $stockAsset->getAssetCurrentPrice()->getPrice();
		$template->dividendSafetyScore = $this->stockDividendSafetyScoreProvider->getForStockAsset($stockAsset);

		$annual = [];
		foreach ($stockAsset->getDividends() as $dividend) {
			$exYear = $dividend->getExDate()->getYear();
			if ($exYear < $year - 5 || $exYear > $year || $dividend->getCurrency() !== $stockAsset->getCurrency()) {
				continue;
			}

			$annual[$exYear] = ($annual[$exYear] ?? 0.0) + $dividend->getAmount();
		}

		ksort($annual);
		$template->annual = $annual;
		$template->maximum = $annual === [] ? 0.0 : max($annual);
		$template->setFile(__DIR__ . '/StockDividendDetailControl.latte');
		$template->render();
	}

	protected function createComponentStockAssetDividendRecordGrid(): Datagrid
	{
		return $this->stockAssetDividendRecordGridFactory->create($this->stockAssetId);
	}

}
