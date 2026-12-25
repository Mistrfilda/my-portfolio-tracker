<?php

declare(strict_types = 1);

namespace App\UI\Control\Datagrid;

use App\Doctrine\Entity;
use App\UI\Base\BaseControlTemplate;
use App\UI\Control\Datagrid\Action\IDatagridAction;
use App\UI\Control\Datagrid\Column\IColumn;
use App\UI\Control\Datagrid\Datasource\IDataSource;
use App\UI\Control\Datagrid\Filter\IFilter;
use App\UI\Control\Datagrid\Pagination\Pagination;
use App\UI\Control\Datagrid\Row\RowRenderer;
use Doctrine\Common\Collections\ArrayCollection;

class DatagridTemplate extends BaseControlTemplate
{

	/** @var ArrayCollection<int, IColumn> */
	public ArrayCollection $columns;

	/** @var ArrayCollection<string, IFilter> */
	public ArrayCollection $filters;

	/** @var array<int|string, Entity> */
	public array $items;

	/** @var ArrayCollection<int, IDatagridAction> */
	public ArrayCollection $actions;

	public IDataSource $datasource;

	public Pagination $pagination;

	public int $itemsCount;

	public RowRenderer|null $rowRenderer;

	/** @var array<string, string|null>|null */
	public array|null $defaultSortFilters;

	public bool $columnSelectionEnabled;

	public bool $rowDetails;

	public bool $compact;

	public bool $actionsInDropdown;

	/** @var list<string> */
	public array $inlineActionIds;

	public string $defaultVisibleColumnsJson;

	public string $visibleColumnsJson;

	public int $activeFilterCount;

}
