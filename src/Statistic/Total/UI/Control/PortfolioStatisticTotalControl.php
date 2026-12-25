<?php

declare(strict_types = 1);

namespace App\Statistic\Total\UI\Control;

use App\Statistic\Total\PortfolioTotalStatisticControlFacade;
use App\UI\Base\BaseControl;
use Nette\Utils\Json;

class PortfolioStatisticTotalControl extends BaseControl
{

	private bool $renderOnlyYears = false;

	public function __construct(
		private PortfolioTotalStatisticControlFacade $portfolioTotalStatisticControlFacade,
	)
	{
	}

	public function renderOnlyYears(): void
	{
		$this->renderOnlyYears = true;
	}

	public function render(): void
	{
		$template = $this->createTemplate(PortfolioStatisticTotalControlTemplate::class);
		assert($template instanceof PortfolioStatisticTotalControlTemplate);
		$template->renderOnlyYears = $this->renderOnlyYears;
		$template->groups = array_reverse($this->portfolioTotalStatisticControlFacade->getData(
			onlyYears: $this->renderOnlyYears,
		));

		$matrix = [];
		if (!$this->renderOnlyYears) {
			foreach ($template->groups as $group) {
				foreach ([$group->getYearValue(), ...$group->getValues()] as $value) {
					$matrix[$group->getYear()][$value->getMonth() ?? 0] = [
						$value->getTimeWeightedReturn(),
						$value->getPeriodProfitWithClosedPositionsAndDividends(),
						$value->getDividendsInPeriod(),
					];
				}
			}
		}

		$template->matrix = Json::encode($matrix);
		$template->setFile(__DIR__ . '/PortfolioStatisticTotalControl.latte');
		$template->render();
	}

}
