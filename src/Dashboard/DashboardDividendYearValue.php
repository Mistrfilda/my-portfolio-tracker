<?php

declare(strict_types = 1);

namespace App\Dashboard;

use App\Stock\Dividend\Record\StockAssetDividendYearSummaryDTO;
use App\UI\Filter\CurrencyFilter;
use App\UI\Icon\SvgIcon;
use App\UI\Tailwind\TailwindColorConstant;

final class DashboardDividendYearValue extends DashboardValue
{

	public readonly int $year;

	public readonly string $gross;

	public readonly float|null $change;

	public function __construct(
		StockAssetDividendYearSummaryDTO $summary,
		StockAssetDividendYearSummaryDTO|null $previous,
	)
	{
		$this->year = $summary->getYear();
		$net = $summary->getSummaryPriceWithoutTax();
		$gross = $summary->getSummaryPriceWithTax();
		$this->gross = CurrencyFilter::format($gross->getPrice(), $gross->getCurrency(), 0);
		$previousNet = $previous?->getSummaryPriceWithoutTax()->getPrice();
		$this->change = $previousNet !== null && $previousNet > 0
			? ($net->getPrice() / $previousNet - 1) * 100
			: null;

		parent::__construct(
			sprintf('Obdržená dividenda celkem za rok %s', $this->year),
			CurrencyFilter::format($net->getPrice(), $net->getCurrency(), 0),
			TailwindColorConstant::EMERALD,
			SvgIcon::ARROW_TRENDING_UP,
			sprintf('Dividenda bez daně celkem %s', $this->gross),
		);
	}

}
