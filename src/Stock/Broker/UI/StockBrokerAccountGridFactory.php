<?php

declare(strict_types = 1);

namespace App\Stock\Broker\UI;

use App\Stock\Broker\StockBrokerAccount;
use App\Stock\Broker\StockBrokerAccountRepository;
use App\UI\Control\Datagrid\Action\DatagridActionParameter;
use App\UI\Control\Datagrid\Datagrid;
use App\UI\Control\Datagrid\DatagridFactory;
use App\UI\Control\Datagrid\Datasource\DoctrineDataSource;
use App\UI\Icon\SvgIcon;
use App\UI\Tailwind\TailwindColorConstant;

class StockBrokerAccountGridFactory
{

	public function __construct(
		private readonly DatagridFactory $datagridFactory,
		private readonly StockBrokerAccountRepository $repository,
	)
	{
	}

	public function create(): Datagrid
	{
		$grid = $this->datagridFactory->create(
			new DoctrineDataSource($this->repository->createQueryBuilderForDatagrid(), overrideDefaultOrder: true),
		);

		$name = $grid->addColumnText('name', 'Název účtu');
		$name->setSortable();

		$grid->addColumnText(
			'provider',
			'Broker',
			static fn (StockBrokerAccount $account): string => $account->getProvider()->getLabel(),
		)->setSortable();

		$grid->addColumnText(
			'accountType',
			'Typ účtu',
			static fn (StockBrokerAccount $account): string => $account->getAccountType()->getLabel(),
		);

		$grid->addColumnText(
			'defaultCurrency',
			'Výchozí měna',
			static function (StockBrokerAccount $account): string {
				$currency = $account->getDefaultCurrency();
				if ($currency === null) {
					return Datagrid::NULLABLE_PLACEHOLDER;
				}

				return $currency->value;
			},
		);

		$grid->addColumnBadge(
			'isDefault',
			'Výchozí',
			TailwindColorConstant::BLUE,
			static fn (StockBrokerAccount $account): string => $account->isDefault() ? 'Ano' : 'Ne',
			static fn (StockBrokerAccount $account): string => $account->isDefault()
				? TailwindColorConstant::BLUE
				: TailwindColorConstant::GRAY,
		);

		$grid->addColumnBadge(
			'isActive',
			'Stav',
			TailwindColorConstant::GREEN,
			static fn (StockBrokerAccount $account): string => $account->isActive() ? 'Aktivní' : 'Neaktivní',
			static fn (StockBrokerAccount $account): string => $account->isActive()
				? TailwindColorConstant::GREEN
				: TailwindColorConstant::GRAY,
		);

		$grid->addColumnText(
			'notes',
			'Poznámky',
			static fn (StockBrokerAccount $account): string => $account->getNotes() ?? Datagrid::NULLABLE_PLACEHOLDER,
		);

		$grid->addAction(
			'edit',
			'Editovat',
			'StockBrokerAccount:edit',
			[new DatagridActionParameter('id', 'id')],
			SvgIcon::PENCIL,
		);

		$grid->addAction(
			'delete',
			'Smazat',
			'delete!',
			[new DatagridActionParameter('id', 'id')],
			SvgIcon::BIN,
			TailwindColorConstant::RED,
			confirmationString: 'Opravdu chcete tento brokerský účet smazat? U napojených pozic se pouze odebere vazba na brokera.',
		);

		return $grid;
	}

}
