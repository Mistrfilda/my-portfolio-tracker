<?php

declare(strict_types = 1);

namespace App\Goal;

use App\Currency\CurrencyEnum;
use App\UI\Control\Datagrid\Column\DatagridRenderableEnum;

enum PortfolioGoalTypeEnum: string implements DatagridRenderableEnum
{

	case TOTAL_INVESTED_AMOUNT = 'total_invested_amount';

	case TOTAL_INCOME = 'total_income';

	case TOTAL_DIVIDEND_AMOUNT = 'total_dividend_amount';

	case MONTHLY_INCOME = 'monthly_income';

	case PORTFOLIO_VALUE = 'portfolio_value';

	case ANNUAL_PERFORMANCE = 'annual_performance';

	case OWN_CONTRIBUTIONS = 'own_contributions';

	case AVERAGE_MONTHLY_DIVIDEND = 'average_monthly_dividend';

	public function format(): string
	{
		return match ($this) {
			self::TOTAL_INVESTED_AMOUNT => 'Investovaná částka',
			self::TOTAL_INCOME => 'Příjem z práce',
			self::MONTHLY_INCOME => 'Měsíční příjem z práce',
			self::TOTAL_DIVIDEND_AMOUNT => 'Příjem z dividend (po zdanění)',
			self::PORTFOLIO_VALUE => 'Celková hodnota portfolia',
			self::ANNUAL_PERFORMANCE => 'Roční výkonnost portfolia (TWR)',
			self::OWN_CONTRIBUTIONS => 'Vlastní investice za období (odhad)',
			self::AVERAGE_MONTHLY_DIVIDEND => 'Průměrný měsíční příjem z dividend',
		};
	}

	public function getCurrency(): CurrencyEnum
	{
		return CurrencyEnum::CZK;
	}

	public function isPercentage(): bool
	{
		return $this === self::ANNUAL_PERFORMANCE;
	}

}
