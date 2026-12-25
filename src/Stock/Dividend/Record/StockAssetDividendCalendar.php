<?php

declare(strict_types = 1);

namespace App\Stock\Dividend\Record;

use App\Currency\CurrencyConversionFacade;
use App\Currency\CurrencyEnum;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastCashflowMonth;
use App\Stock\Dividend\StockAssetDividendTypeEnum;
use Doctrine\ORM\NoResultException;
use Mistrfilda\Datetime\Types\ImmutableDateTime;

final class StockAssetDividendCalendar
{

	/**
	 * @var array<int, array{
	 *     paid: float, expected: float,
	 *     items: list<array{name: string, date: ImmutableDateTime|null, amount: float, expected: bool}>
	 * }>
	 */
	public array $months = [];

	public float $paid = 0.0;

	public float $expected = 0.0;

	public float $previous = 0.0;

	public float|null $growth = null;

	public float $maximum = 0.0;

	public int $unknownDate = 0;

	public int $missingRate = 0;

	/**
	 * @param array<StockAssetDividendRecord> $records
	 * @param array<StockAssetDividendForecastCashflowMonth> $forecast
	 */
	public function __construct(
		public readonly int $year,
		ImmutableDateTime $now,
		array $records,
		array $forecast,
		CurrencyConversionFacade $conversions,
		public readonly bool $byExDate = true,
	)
	{
		$this->months = array_fill(1, 12, ['paid' => 0.0, 'expected' => 0.0, 'items' => []]);
		$known = [];
		foreach ($records as $record) {
			$event = $record->getStockAssetDividend();
			$date = $byExDate ? $event->getExDate() : $event->getPaymentDate();
			$asset = $event->getStockAsset();
			if ($event->getDividendType() === StockAssetDividendTypeEnum::REGULAR) {
				$id = $asset->getId()->toString();
				if ($event->getExDate()->getYear() === $year) {
					$known[$id][$event->getExDate()->getMonth()] = true;
				}

				if ($date?->getYear() === $year) {
					$known[$id][$date->getMonth()] = true;
				}
			}

			if ($date === null) {
				if ($event->getExDate()->getYear() === $year) {
					$this->unknownDate++;
				}

				continue;
			}

			$previous = $date->getYear() === $year - 1;
			if ($previous && $year === $now->getYear() && $date->format('m-d') > $now->format('m-d')) {
				continue;
			}

			if (!$previous && $date->getYear() !== $year) {
				continue;
			}

			try {
				$amount = $conversions->getConvertedSummaryPrice(
					$record->getSummaryPrice(),
					CurrencyEnum::CZK,
					$event->getExDate(),
				)->getPrice();
			} catch (NoResultException) {
				$this->missingRate++;
				continue;
			}

			if ($previous) {
				$this->previous += $amount;
				continue;
			}

			$this->add(
				$date->getMonth(),
				$asset->getName(),
				$date,
				$amount,
				$date->format('Y-m-d') > $now->format('Y-m-d'),
			);
		}

		foreach ($forecast as $period) {
			$month = $period->getMonth();
			if (
				$period->getYear() !== $year
				|| $year < $now->getYear()
				|| (
					$year === $now->getYear()
					&& $month < $now->getMonth()
				)
			) {
				continue;
			}

			foreach ($period->getItems() as $item) {
				$asset = $item->getStockAsset();
				if ($item->isConfirmed() || isset($known[$asset->getId()->toString()][$month])) {
					continue;
				}

				if ($item->getNetAmountInCzk() <= 0.0) {
					if ($item->getNetAmount() > 0.0) {
						$this->missingRate++;
					}

					continue;
				}

				$this->add($month, $asset->getName(), null, $item->getNetAmountInCzk(), true);
			}
		}

		if ($this->previous > 0 && $year <= $now->getYear() && $this->missingRate === 0) {
			$this->growth = ($this->paid / $this->previous - 1) * 100;
		}
	}

	private function add(int $month, string $name, ImmutableDateTime|null $date, float $amount, bool $expected): void
	{
		$period = $this->months[$month];
		if ($expected) {
			$this->expected += $amount;
			$period['expected'] += $amount;
		} else {
			$this->paid += $amount;
			$period['paid'] += $amount;
		}

		$this->maximum = max($this->maximum, $period['paid'] + $period['expected']);
		$period['items'][] = [
			'name' => $name,
			'date' => $date,
			'amount' => $amount,
			'expected' => $expected,
		];
		$this->months[$month] = $period;
	}

}
