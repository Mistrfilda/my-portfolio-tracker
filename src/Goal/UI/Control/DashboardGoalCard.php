<?php

declare(strict_types = 1);

namespace App\Goal\UI\Control;

use App\Currency\CurrencyEnum;
use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalTypeEnum;
use App\UI\Filter\GoalValueFilter;
use App\UI\Icon\SvgIcon;

final readonly class DashboardGoalCard
{

	public int $order;

	public string $title;

	public SvgIcon $icon;

	public string $iconColor;

	public float $progress;

	public bool $done;

	public function __construct(public PortfolioGoal $goal)
	{
		[$this->order, $title, $this->icon, $this->iconColor] = match ($goal->getType()) {
			PortfolioGoalTypeEnum::ANNUAL_PERFORMANCE => [0, 'Výkonnost portfolia (TWR)', SvgIcon::PRESENTATION_CHART_UP, 'bg-blue-50 text-blue-600'],
			PortfolioGoalTypeEnum::PORTFOLIO_VALUE => [1, 'Hodnota portfolia', SvgIcon::BRIEFCASE, 'bg-violet-50 text-violet-700'],
			PortfolioGoalTypeEnum::TOTAL_INVESTED_AMOUNT => [2, 'Investovaná částka', SvgIcon::CIRCLE_STACK, 'bg-cyan-50 text-cyan-700'],
			PortfolioGoalTypeEnum::TOTAL_DIVIDEND_AMOUNT => [3, 'Čisté dividendy', SvgIcon::BANKNOTES, 'bg-emerald-50 text-emerald-700'],
			PortfolioGoalTypeEnum::AVERAGE_MONTHLY_DIVIDEND => [
				4,
				'Průměrné měsíční dividendy',
				SvgIcon::BANKNOTES,
				'bg-emerald-50 text-emerald-700',
			],
			PortfolioGoalTypeEnum::TOTAL_INCOME, PortfolioGoalTypeEnum::MONTHLY_INCOME => [
				5,
				'Příjem z práce',
				SvgIcon::INCOME_CHART,
				'bg-indigo-50 text-indigo-700',
			],
			PortfolioGoalTypeEnum::OWN_CONTRIBUTIONS => [6, 'Vlastní vklady (odhad)', SvgIcon::CREDIT_CARD, 'bg-teal-50 text-teal-700'],
		};
		$this->title = $goal->getName() ?? $title;
		$this->progress = min(100.0, max(0.0, $goal->getCompletionPercentage()));
		$this->done = $this->progress >= 100;
	}

	public function format(float $value, bool $difference = false): string
	{
		if ($this->goal->getType()->isPercentage()) {
			return $difference
				? GoalValueFilter::format($value, $this->goal, true)
				: number_format($value, 2, ',', ' ') . ' %';
		}

		$currency = $this->goal->getCurrency();
		$unit = $currency === CurrencyEnum::CZK ? 'Kč' : $currency->format();
		return number_format($value, 0, ',', ' ') . ' ' . $unit;
	}

}
