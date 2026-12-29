<?php

declare(strict_types = 1);

namespace App\Mcp\Tool;

use App\Cash\Income\WorkMonthlyIncome\Api\WorkIncomeProvider;
use App\Mcp\Support\ReportInput;
use App\Utils\TypeValidator;
use Mistrfilda\Datetime\DatetimeFactory;
use const DATE_ATOM;

class WorkIncomeTool
{

	public function __construct(
		private readonly WorkIncomeProvider $income,
		private readonly DatetimeFactory $clock,
	)
	{
	}

	/** @return array<string, mixed> */
	public function execute(int|null $year = null): array
	{
		$now = $this->clock->createNow();
		$year ??= $now->getYear();
		ReportInput::period($year);
		$data = $this->income->get($year);
		$goal = TypeValidator::validateNullableFloat($data['goal']);
		$days = TypeValidator::validateNullableInt($data['workingDaysLeft']);
		$progress = null;
		foreach (TypeValidator::validateArray($data['items']) as $row) {
			$item = TypeValidator::validateArray($row);
			if ($item['month'] !== $data['currentMonth'] || $goal === null || $goal <= 0) {
				continue;
			}

			$amount = TypeValidator::validateFloat($item['amount']);
			$rate = TypeValidator::validateInt($item['hourlyRate']);
			$remaining = max(0.0, $goal - $amount);
			$hours = $rate > 0 ? $remaining / $rate : null;
			$progress = [
				'completionPercent' => round($amount / $goal * 100, 2),
				'remainingAmount' => round($remaining, 2),
				'hoursNeeded' => $hours === null ? null : round($hours, 2),
				'hoursPerWorkingDay' => $hours !== null && $days > 0 ? round($hours / $days, 2) : null,
			];
			break;
		}

		return [
			'generatedAt' => $now->format(DATE_ATOM),
			...$data,
			'currentMonthProgress' => $progress,
		];
	}

}
