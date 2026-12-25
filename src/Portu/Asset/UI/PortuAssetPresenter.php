<?php

declare(strict_types = 1);

namespace App\Portu\Asset\UI;

use App\Asset\Price\AssetPriceService;
use App\Portu\Position\PortuPositionRepository;
use App\Portu\Position\UI\PortuPositionPriceFormFactory;
use App\UI\Base\BaseAdminPresenter;
use App\UI\Control\Chart\ChartControl;
use App\UI\Control\Chart\ChartControlFactory;
use App\UI\Control\Chart\ChartType;
use App\UI\Control\Datagrid\Datagrid;
use App\UI\Control\Form\AdminForm;
use App\UI\FlashMessage\FlashMessageType;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Application\BadRequestException;
use Nette\Utils\Json;

/**
 * @property-read PortuAssetPresenterTemplate $template
 */
class PortuAssetPresenter extends BaseAdminPresenter
{

	private PortuPositionOverview|null $overview = null;

	public function __construct(
		private readonly PortuAssetGridFactory $portuAssetGridFactory,
		private readonly PortuPositionRepository $positionRepository,
		private readonly PortuPositionPriceFormFactory $priceFormFactory,
		private readonly AssetPriceService $assetPriceService,
		private readonly ChartControlFactory $chartControlFactory,
		private readonly DatetimeFactory $datetimeFactory,
	)
	{
		parent::__construct();
	}

	public function actionDefault(string|null $positionId = null): void
	{
		$positions = $this->positionRepository->findAllOpenedForAppAdmin($this->currentAppAdminGetter->getAppAdmin());
		$this->template->positions = $positions;
		foreach ($positions as $position) {
			if ($position->getId()->toString() === $positionId || ($positionId === null && count($positions) === 1)) {
				$this->overview = new PortuPositionOverview($position);
				return;
			}
		}

		if ($positionId !== null) {
			throw new BadRequestException('Position not found.');
		}
	}

	public function renderDefault(): void
	{
		$this->template->heading = 'Portu';
		$this->template->overview = $this->overview;
		if ($this->overview !== null) {
			$position = $this->overview->position;
			$this->template->profit = $this->assetPriceService->getAssetPriceDiff(
				$position->getCurrentTotalAmount(),
				$position->getTotalInvestedAmount(),
			);
			$this->template->historyJson = Json::encode($this->overview->history);
			$this->template->today = $this->datetimeFactory->createToday()->format('Y-m-d');
		}
	}

	protected function createComponentQuickPriceForm(): AdminForm
	{
		$overview = $this->requireOverview();
		$position = $overview->position;
		return $this->priceFormFactory->createQuick(
			$position,
			$overview->recent[0] ?? null,
			function () use ($position): void {
				$this->flashMessage('Hodnota pozice byla uložena.', FlashMessageType::SUCCESS);
				$this->redirect('default', ['positionId' => $position->getId()->toString()]);
			},
		);
	}

	protected function createComponentPositionChart(): ChartControl
	{
		return $this->chartControlFactory->create(
			ChartType::LINE,
			new PortuPositionChartDataProvider($this->requireOverview()),
		);
	}

	private function requireOverview(): PortuPositionOverview
	{
		return $this->overview ?? throw new BadRequestException('Select a position first.');
	}

	protected function createComponentPortuAssetGrid(): Datagrid
	{
		return $this->portuAssetGridFactory->create();
	}

}
