<?php

declare(strict_types = 1);

namespace App\Goal;

use App\UI\Control\Datagrid\Column\DatagridRenderableEnum;
use Mistrfilda\Datetime\Types\ImmutableDateTime;

enum PortfolioGoalRepeatableEnum: string implements DatagridRenderableEnum
{

	case MONTHLY = 'monthly';

	case WEEKLY = 'weekly';

	case QUARTERLY = 'quarterly';

	case YEARLY = 'yearly';

	public function format(): string
	{
		return match ($this) {
			self::WEEKLY => 'Týdně',
			self::MONTHLY => 'Měsíčně',
			self::QUARTERLY => 'Čtvrtletně',
			self::YEARLY => 'Ročně',
		};
	}

	/** @return array{ImmutableDateTime, ImmutableDateTime} */
	public function periodContaining(ImmutableDateTime $now): array
	{
		$first = $now->modify('first day of this month')->setTime(0, 0);
		$quarter = $first->deductMonthsFromDatetime(($first->getMonth() - 1) % 3);
		return match ($this) {
			self::WEEKLY => [$now->modify('monday this week'), $now->modify('sunday this week')],
			self::MONTHLY => [$first, $first->modify('last day of this month')],
			self::QUARTERLY => [$quarter, $quarter->modify('+3 months -1 day')],
			self::YEARLY => [$first->modify('first day of January'), $first->modify('last day of December')],
		};
	}

	/**
	 * @return array<string, string>
	 */
	public static function getFormOptions(): array
	{
		$options = [];
		foreach ([self::WEEKLY, self::MONTHLY, self::QUARTERLY, self::YEARLY] as $period) {
			$options[$period->value] = $period->format();
		}

		return $options;
	}

}
