<?php

declare(strict_types = 1);

namespace App\Goal\UI\Control;

use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalRepository;
use App\UI\Base\BaseControl;
use Mistrfilda\Datetime\DatetimeFactory;

class PortfolioGoalControl extends BaseControl
{

	public function __construct(
		private readonly PortfolioGoalRepository $portfolioGoalRepository,
		private readonly DatetimeFactory $datetimeFactory,
	)
	{

	}

	public function render(): void
	{
		$template = $this->createTemplate(PortfolioGoalControlTemplate::class);
		assert($template instanceof PortfolioGoalControlTemplate);

		$template->now = $this->datetimeFactory->createNow();
		$goals = $this->portfolioGoalRepository->findActive($template->now);
		$template->groups = DashboardGoalGroup::fromGoals($goals, $template->now);
		$template->total = count($goals);
		$template->hasPerformance = array_any(
			$goals,
			static fn (PortfolioGoal $goal): bool => $goal->getType()->isPercentage(),
		);
		foreach ($template->groups as $group) {
			$template->completed += $group->completed;
		}

		$template->setFile(__DIR__ . '/PortfolioGoalControl.latte');
		$template->render();
	}

}
