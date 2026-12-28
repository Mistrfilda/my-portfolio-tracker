<?php

declare(strict_types = 1);

namespace App\Goal\UI;

use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalRepository;
use App\Goal\PortfolioGoalResults;
use App\UI\Control\Datagrid\Action\DatagridActionParameter;
use App\UI\Control\Datagrid\Datagrid;
use App\UI\Control\Datagrid\DatagridFactory;
use App\UI\Control\Datagrid\Datasource\DoctrineDataSource;
use App\UI\Control\Datagrid\Sort\SortDirectionEnum;
use App\UI\Filter\CurrencyFilter;
use App\UI\Icon\SvgIcon;
use App\UI\Tailwind\TailwindColorConstant;
use Mistrfilda\Datetime\Types\ImmutableDateTime;

class PortfolioGoalGridFactory
{

	public function __construct(
		private DatagridFactory $datagridFactory,
		private PortfolioGoalRepository $portfolioGoalRepository,
	)
	{
	}

	public function create(int $year): Datagrid
	{
		$query = $this->portfolioGoalRepository->createQueryBuilder();
		$query->andWhere('portfolioGoal.endDate >= :from AND portfolioGoal.endDate < :until')
			->setParameter('from', new ImmutableDateTime($year . '-01-01'))
			->setParameter('until', new ImmutableDateTime(($year + 1) . '-01-01'));
		$grid = $this->datagridFactory->create(new DoctrineDataSource($query));
		$grid->setCompact();
		$grid->enableColumnSelection();
		$grid->setActionsInDropdown();
		$grid->setLimit(30);

		$grid->addColumnText('type', 'Typ cíle');
		$grid->addColumnDate('startDate', 'Začátek')->setFormat('j.n.Y');
		$grid->addColumnDate('endDate', 'Konec')->setFormat('j.n.Y')->setSortable(SortDirectionEnum::DESC);
		$grid->addColumnDatetime('updatedAt', 'Aktualizováno')->setDefaultVisible(false)->setMobileVisible(false);
		$grid->addColumnBadge(
			'active',
			'Stav',
			TailwindColorConstant::GRAY,
			static fn (PortfolioGoal $goal): string => match (true) {
				$goal->isActive() => 'Běží',
				!PortfolioGoalResults::isClosed($goal) => 'Nezahájeno',
				$goal->getValueAtEnd() >= $goal->getGoal() => 'Splněno',
				default => 'Nesplněno',
			},
			static fn (PortfolioGoal $goal): string => match (true) {
				$goal->isActive() => TailwindColorConstant::BLUE,
				!PortfolioGoalResults::isClosed($goal) => TailwindColorConstant::GRAY,
				$goal->getValueAtEnd() >= $goal->getGoal() => TailwindColorConstant::GREEN,
				default => TailwindColorConstant::RED,
			},
		);

		$grid->addColumnText(
			'goal',
			'Cílová částka',
			static fn (PortfolioGoal $goal): string => CurrencyFilter::format($goal->getGoal(), $goal->getCurrency()),
		);
		$grid->addColumnText(
			'currentValue',
			'Dosaženo',
			static fn (PortfolioGoal $goal): string => CurrencyFilter::format(
				$goal->getCurrentValue(),
				$goal->getCurrency(),
			),
		);
		$grid->addColumnText('repeatable', 'Opakování')->setDefaultVisible(false)->setMobileVisible(false);
		$grid->addColumnText(
			'valueAtStart',
			'Hodnota na začátku',
			static fn (PortfolioGoal $goal): string => CurrencyFilter::format(
				$goal->getValueAtStart(),
				$goal->getCurrency(),
			),
		)->setDefaultVisible(false)->setMobileVisible(false);
		$grid->addColumnText(
			'valueAtEnd',
			'Hodnota na konci',
			static fn (PortfolioGoal $goal): string => CurrencyFilter::format(
				$goal->getValueAtEnd(),
				$goal->getCurrency(),
			),
		)->setDefaultVisible(false)->setMobileVisible(false);

		$grid->addAction(
			'edit',
			'Editovat',
			'PortfolioGoal:edit',
			[
				new DatagridActionParameter('id', 'id'),
			],
			SvgIcon::PENCIL,
			TailwindColorConstant::BLUE,
		);

		$grid->addAction(
			'start',
			'Start',
			'startGoal!',
			[new DatagridActionParameter('id', 'id')],
			SvgIcon::EYE,
			TailwindColorConstant::GREEN,
		)->setConditionCallback(static fn (PortfolioGoal $goal): bool => !$goal->isActive());

		$grid->addAction(
			'end',
			'Ukončit',
			'endGoal!',
			[new DatagridActionParameter('id', 'id')],
			SvgIcon::EYE_CLOSED,
			TailwindColorConstant::RED,
		);

		return $grid;
	}

}
