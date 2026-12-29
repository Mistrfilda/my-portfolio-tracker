<?php

declare(strict_types = 1);

namespace App\Goal\UI;

use App\Goal\PortfolioGoalOverview;
use App\Goal\PortfolioGoalRepository;
use App\Goal\PortfolioGoalUpdateFacade;
use App\UI\Base\BaseAdminPresenter;
use App\UI\Control\Datagrid\Datagrid;
use App\UI\Control\Form\AdminForm;
use App\UI\FlashMessage\FlashMessageType;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Utils\Json;

/**
 * @property-read PortfolioGoalPresenterTemplate $template
 */
class PortfolioGoalPresenter extends BaseAdminPresenter
{

	public function __construct(
		private PortfolioGoalGridFactory $portfolioGoalGridFactory,
		private PortfolioGoalRepository $portfolioGoalRepository,
		private PortfolioGoalFormFactory $portfolioGoalFormFactory,
		private PortfolioGoalUpdateFacade $portfolioGoalUpdateFacade,
		private DatetimeFactory $datetimeFactory,
	)
	{
		parent::__construct();
	}

	public function actionDefault(int|null $year = null, string|null $goalId = null): void
	{
		$now = $this->datetimeFactory->createNow();
		$overview = new PortfolioGoalOverview(
			$this->portfolioGoalRepository->findAll(),
			(int) $now->format('Y'),
			$year,
		);
		$this->template->now = $now;
		$this->template->overview = $overview;
		$this->template->chartGoal = $overview->getChartGoal($goalId);
		$this->template->heading = 'Cíle portfolia';
	}

	public function renderDefault(): void
	{
		$charts = [];
		foreach ($this->template->overview->goals as $id => $goal) {
			if ($goal->getStatistics() !== []) {
				$charts[$id] = (new PortfolioGoalChartDataProvider($goal))->getChartData();
			}
		}

		$this->template->goalCharts = Json::encode($charts);
	}

	public function handleStartGoal(string $id): void
	{
		if ($this->portfolioGoalUpdateFacade->startGoal($this->processParameterRequiredUuid())) {
			$this->flashMessage('Cíl byl zahájen');
		} else {
			$this->flashMessage('Pro zahájení cíle zatím chybí data.', FlashMessageType::WARNING);
		}

		$this->redirect('this');
	}

	public function handleEndGoal(string $id): void
	{
		$this->flashMessage('Cíl byl ukončen');
		$this->portfolioGoalUpdateFacade->endGoal($this->processParameterRequiredUuid());
		$this->redirect('this');
	}

	public function renderEdit(string|null $id): void
	{
		if ($id !== null) {
			$portfolioGoal = $this->portfolioGoalRepository->getById($this->processParameterRequiredUuid());
			$this->template->heading = sprintf(
				'Úprava cíle %s',
				$portfolioGoal->getTitle(),
			);
		} else {
			$this->template->heading = 'Přidání nového cíle';
		}
	}

	protected function createComponentPortfolioGoalForm(): AdminForm
	{
		$id = $this->processParameterUuid();

		$onSuccess = function (int $year) use ($id): void {
			if ($id === null) {
				$this->flashMessage('Cíl úspěšně vytvořen', FlashMessageType::SUCCESS);
			} else {
				$this->flashMessage('Cíl úspěšně upraven', FlashMessageType::SUCCESS);
			}

			$this->redirect('PortfolioGoal:default', ['year' => $year]);
		};

		return $this->portfolioGoalFormFactory->create($id, $onSuccess);
	}

	protected function createComponentPortfolioGoalGrid(): Datagrid
	{
		return $this->portfolioGoalGridFactory->create($this->template->overview->year);
	}

}
