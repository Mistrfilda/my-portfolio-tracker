<?php

declare(strict_types = 1);

namespace App\Stock\Dividend\UI;

use App\UI\Base\BaseSysadminPresenter;
use App\UI\Control\Datagrid\Datagrid;
use Nette\Application\Attributes\Persistent;

/**
 * @property-read StockAssetDividendDetailTemplate $template
 */
class StockAssetDividendDetailPresenter extends BaseSysadminPresenter
{

	#[Persistent]
	public bool $heldOnly = false;

	public function __construct(
		private StockAssetDividendGridFactory $stockAssetDividendGridFactory,
	)
	{
		parent::__construct();
	}

	public function beforeRender(): void
	{
		parent::beforeRender();
		$this->template->heading = 'Dividendy';
		$this->template->heldOnly = $this->heldOnly;
	}

	protected function createComponentStockAssetDividendGrid(): Datagrid
	{
		return $this->stockAssetDividendGridFactory->create(heldOnly: $this->heldOnly);
	}

}
