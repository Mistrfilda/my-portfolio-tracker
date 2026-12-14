<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis\InvestmentPlan\UI;

use App\Stock\AiAnalysis\InvestmentPlan\StockAiInvestmentPlan;
use App\Stock\AiAnalysis\InvestmentPlan\StockAiInvestmentPlanRepository;
use App\UI\Control\Datagrid\Action\DatagridActionParameter;
use App\UI\Control\Datagrid\Column\ColumnAlignmentEnum;
use App\UI\Control\Datagrid\Datagrid;
use App\UI\Control\Datagrid\DatagridFactory;
use App\UI\Control\Datagrid\Datasource\DoctrineDataSource;
use App\UI\Filter\AssetPriceFilter;
use App\UI\Filter\PercentageFilter;
use App\UI\Icon\SvgIcon;
use App\UI\Tailwind\TailwindColorConstant;
use App\Utils\TypeValidator;

class StockAiInvestmentPlanGridFactory
{

	public function __construct(
		private readonly DatagridFactory $datagridFactory,
		private readonly StockAiInvestmentPlanRepository $investmentPlanRepository,
	)
	{
	}

	public function create(): Datagrid
	{
		$grid = $this->datagridFactory->create(
			new DoctrineDataSource($this->investmentPlanRepository->createQueryBuilder()),
		);
		$grid->setLimit(10);
		$grid->setCompact();
		$grid->addColumnDatetime('createdAt', 'Vytvořeno')->setFormat('d.m.Y H:i')->setSortable();
		$grid->addColumnText(
			'requestedAmount',
			'Částka',
			static fn (StockAiInvestmentPlan $plan): string => AssetPriceFilter::format($plan->getRequestedAmount()),
		)->setAlignment(ColumnAlignmentEnum::RIGHT);
		$grid->addColumnText(
			'portfolioPercent',
			'Podíl portfolia',
			static fn (StockAiInvestmentPlan $plan): string => PercentageFilter::format(
				$plan->getRequestedAmountToPortfolioPercent(),
			),
		)->setAlignment(ColumnAlignmentEnum::RIGHT);
		$grid->addColumnText(
			'allocations',
			'Doporučené akcie',
			static function (StockAiInvestmentPlan $plan): string {
				$tickers = array_map(
					static fn (array $allocation): string => TypeValidator::validateString(
						$allocation['stockAssetTicker'],
					),
					$plan->getAllocations(),
				);

				return $tickers === []
					? ($plan->getProcessedAt() === null ? '—' : 'Hotovost')
					: implode(' · ', $tickers);
			},
		);
		$grid->addColumnBadge(
			'status',
			'Stav',
			TailwindColorConstant::GREEN,
			static fn (StockAiInvestmentPlan $plan): string => $plan->getProcessedAt() === null
				? 'Čeká na Codex'
				: 'Zpracováno',
			static fn (StockAiInvestmentPlan $plan): string => $plan->getProcessedAt() === null
				? TailwindColorConstant::YELLOW
				: TailwindColorConstant::GREEN,
		);
		$grid->addColumnDatetime('processedAt', 'Zpracováno')->setFormat('d.m.Y H:i')->setSortable();
		$grid->addAction(
			'detail',
			'Detail',
			'StockAiInvestmentPlan:detail',
			[new DatagridActionParameter('id', 'id')],
			SvgIcon::EYE,
			TailwindColorConstant::BLUE,
		);

		return $grid;
	}

}
