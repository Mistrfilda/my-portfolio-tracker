<?php

declare(strict_types = 1);

namespace App\Stock\Asset\UI;

use App\Stock\Position\Closed\UI\StockAssetClosedPositionListControl;
use App\Stock\Position\Closed\UI\StockAssetClosedPositionListControlFactory;
use App\UI\Base\BaseAdminPresenter;

/**
 * @property-read StockAssetClosedPositionDetailTemplate $template
 */
class StockAssetClosedPositionDetailPresenter extends BaseAdminPresenter
{

	public function __construct(
		private readonly StockAssetClosedPositionListControlFactory $stockAssetClosedPositionListControlFactory,
	)
	{
		parent::__construct();
	}

	public function renderDefault(int|null $year = null, bool $historical = false): void
	{
		$this->template->heading = 'Zavřené akciové pozice';
		$this->template->year = $year !== null && $year >= 1000 && $year <= 9999 ? $year : null;
		$this->template->historical = $historical;
	}

	protected function createComponentStockAssetClosedPositionListControl(): StockAssetClosedPositionListControl
	{
		return $this->stockAssetClosedPositionListControlFactory->create();
	}

}
