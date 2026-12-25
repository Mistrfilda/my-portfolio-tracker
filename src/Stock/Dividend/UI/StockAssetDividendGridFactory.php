<?php

declare(strict_types = 1);

namespace App\Stock\Dividend\UI;

use App\Stock\Asset\StockAssetRepository;
use App\Stock\Dividend\StockAssetDividend;
use App\Stock\Dividend\StockAssetDividendRepository;
use App\UI\Control\Datagrid\Action\DatagridActionParameter;
use App\UI\Control\Datagrid\Datagrid;
use App\UI\Control\Datagrid\DatagridFactory;
use App\UI\Control\Datagrid\Datasource\DoctrineDataSource;
use App\UI\Control\Datagrid\Sort\SortDirectionEnum;
use App\UI\Filter\CurrencyFilter;
use App\UI\Filter\DateFormatFilter;
use App\UI\Icon\SvgIcon;
use App\UI\Tailwind\TailwindColorConstant;
use Ramsey\Uuid\UuidInterface;

class StockAssetDividendGridFactory
{

	public function __construct(
		private StockAssetDividendRepository $stockAssetDividendRepository,
		private DatagridFactory $datagridFactory,
		private StockAssetRepository $assets,
		private DateFormatFilter $dates,
	)
	{
	}

	public function create(UuidInterface|null $stockAssetId = null, bool $heldOnly = false): Datagrid
	{
		$qb = $this->stockAssetDividendRepository->createQueryBuilder();

		if ($stockAssetId !== null) {
			$qb->andWhere(
				$qb->expr()->eq('stockAssetDividend.stockAsset', ':stockAsset'),
			);

			$qb->setParameter('stockAsset', $stockAssetId);
		}

		if ($heldOnly) {
			$assets = $this->assets->findWithPositionsForCurrentAppAdmin(true);
			if ($assets === []) {
				$qb->andWhere('1 = 0');
			} else {
				$qb->andWhere($qb->expr()->in('stockAsset.id', ':heldAssets'));
				$qb->setParameter(
					'heldAssets',
					array_map(static fn ($asset): string => $asset->getId()->toString(), $assets),
				);
			}
		}

		$grid = $this->datagridFactory->create(
			new DoctrineDataSource($qb),
		);

		if ($stockAssetId === null) {
			$stockAsset = $grid->addColumnText(
				'stockAsset',
				'Akcie',
				static fn (StockAssetDividend $stockAssetDividend): string => sprintf(
					'%s (%s)',
					$stockAssetDividend->getStockAsset()->getName(),
					$stockAssetDividend->getStockAsset()->getTicker(),
				),
				'stockAsset.name',
			);

			$stockAsset->setFilterText();
			$stockAsset->setSortable();
		}

		$grid->addColumnDate('exDate', 'Ex-date')->setSortable(SortDirectionEnum::DESC);
		$grid->addColumnText(
			'paymentDate',
			'Datum výplaty',
			fn (StockAssetDividend $event): string => $event->getPaymentDate() === null
				? 'Neoznámeno'
				: $this->dates->format($event->getPaymentDate()),
		)->setSortable();
		$grid->addColumnDate('declarationDate', 'Oznámeno');
		$grid->addColumnText(
			'amount',
			'Částka',
			static fn (StockAssetDividend $stockAssetDividend): string => CurrencyFilter::format(
				$stockAssetDividend->getAmount(),
				$stockAssetDividend->getCurrency(),
			),
		);

		$grid->addColumnBadge('dividendType', 'Typ dividendy', TailwindColorConstant::TEAL);

		$grid->addAction(
			'edit',
			'Editovat',
			'StockAssetDividend:edit',
			[
				new DatagridActionParameter('id', 'id'),
				new DatagridActionParameter('stockAssetId', 'stockAssetId'),
			],
			SvgIcon::PENCIL,
			TailwindColorConstant::BLUE,
		);

		return $grid;
	}

}
