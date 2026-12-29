<?php

declare(strict_types = 1);

namespace App\Stock\Asset\UI\Detail\Control;

use App\Stock\AiAnalysis\UI\Control\StockAssetAiAnalysisControl;
use App\Stock\AiAnalysis\UI\Control\StockAssetAiAnalysisControlFactory;
use App\Stock\Dividend\UI\Detail\StockDividendDetailControl;
use App\Stock\Dividend\UI\Detail\StockDividendDetailControlFactory;
use App\Stock\Dividend\UI\StockAssetDividendDetailService;
use App\Stock\Position\StockPositionFacade;
use App\Stock\Valuation\UI\Control\Detail\StockValuationDetailControl;
use App\Stock\Valuation\UI\Control\Detail\StockValuationDetailControlFactory;
use App\UI\Base\BaseControl;
use App\UI\Control\Chart\ChartControl;
use App\UI\Control\Chart\ChartControlFactory;
use App\UI\Control\Chart\ChartType;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Utils\Json;
use Ramsey\Uuid\UuidInterface;
use function assert;

class StockAssetDetailControl extends BaseControl
{

	private const array CHART_OPTIONS = [
		1 => '1D',
		5 => '5D',
		30 => '1M',
		60 => '2M',
		90 => '3M',
		180 => '6M',
		365 => '1R',
	];

	public function __construct(
		private UuidInterface $id,
		private int $currentChartDays,
		private StockAssetDividendDetailService $dividendService,
		private StockPositionFacade $stockPositionFacade,
		private StockAssetDetailPriceChartProvider $stockAssetDetailPriceChartProvider,
		private DatetimeFactory $datetimeFactory,
		private ChartControlFactory $chartControlFactory,
		private StockDividendDetailControlFactory $stockDividendDetailControlFactory,
		private StockValuationDetailControlFactory $stockValuationDetailControlFactory,
		private StockAssetAiAnalysisControlFactory $stockAssetAiAnalysisControlFactory,
	)
	{
	}

	public function render(): void
	{
		$template = $this->createTemplate(StockAssetDetailControlTemplate::class);
		assert($template instanceof StockAssetDetailControlTemplate);

		$detail = $this->stockPositionFacade->getStockAssetDetailDTO($this->id);
		$template->openStockAssetDetailDTO = $detail;
		$template->stockAsset = $detail->getStockAsset();
		$template->dividendTotal = $this->dividendService->getDetailDTOTotal($template->stockAsset);
		$net = $template->dividendTotal->getDividendRecordSummaryPrice()->getPrice();
		$gain = $detail->getCurrentPriceDiff()->getPriceDifference();
		$template->gainIncludingDividends = $gain + $net;
		$template->priceGainShare = $gain >= 0 && $net >= 0 && $gain + $net > 0 ? 100 * $gain / ($gain + $net) : null;

		$purchases = [];
		foreach ($detail->getPositions() as $position) {
			$order = $position->getStockPosition();
			$purchases[] = [
				'date' => $order->getOrderDate()->format('Y-m-d'),
				'price' => $order->getPricePerPiece()->getPrice(),
				'quantity' => $order->getOrderPiecesCount(),
			];
		}

		$template->purchases = Json::encode($purchases);
		$template->now = $this->datetimeFactory->createNow();
		$template->chartOptions = self::CHART_OPTIONS;
		$template->currentChartDays = isset(self::CHART_OPTIONS[$this->currentChartDays])
			? $this->currentChartDays
			: 365;
		$template->setFile(__DIR__ . '/StockAssetDetailControl.latte');
		$template->render();
	}

	protected function createComponentStockAssetPriceChart(): ChartControl
	{
		$chartProvider = clone $this->stockAssetDetailPriceChartProvider;
		$chartProvider->setId($this->id);
		$chartProvider->setNumberOfDays(365);

		return $this->chartControlFactory->create(
			ChartType::LINE,
			$chartProvider,
		);
	}

	protected function createComponentStockDividendDetailControl(): StockDividendDetailControl
	{
		return $this->stockDividendDetailControlFactory->create($this->id);
	}

	protected function createComponentStockValuationDetailControl(): StockValuationDetailControl
	{
		return $this->stockValuationDetailControlFactory->create($this->id);
	}

	protected function createComponentStockAssetAiAnalysisControl(): StockAssetAiAnalysisControl
	{
		return $this->stockAssetAiAnalysisControlFactory->create($this->id);
	}

}
