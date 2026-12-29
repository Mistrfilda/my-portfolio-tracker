<?php

declare(strict_types = 1);

namespace App\Mcp\Tool;

use App\Cash\Bank\Account\BankAccountTypeEnum;
use App\Cash\Income\Bank\BankIncome;
use App\Cash\Income\Bank\BankIncomeRepository;
use App\Currency\CurrencyEnum;
use App\Mcp\Support\McpInvalidInputException;
use App\Mcp\Support\ReportInput;
use Mistrfilda\Datetime\DatetimeFactory;
use const DATE_ATOM;

class IncomeTool
{

	public function __construct(
		private readonly BankIncomeRepository $income,
		private readonly DatetimeFactory $clock,
	)
	{
	}

	/** @return array<string, mixed> */
	public function execute(
		int|null $year = null,
		int|null $month = null,
		string|null $accountType = null,
		string $section = 'summary',
		int $offset = 0,
	): array
	{
		$now = $this->clock->createNow();
		$year ??= $now->getYear();
		ReportInput::period($year, $month);
		ReportInput::bankSection($section, $offset);
		$types = BankAccountTypeEnum::cases();
		if ($accountType !== null) {
			$type = BankAccountTypeEnum::tryFrom($accountType)
				?? throw new McpInvalidInputException('accountType must be personal or business.');
			$types = [$type];
		}

		$records = [];
		$byType = [];
		$accounts = [];
		$months = [];
		$lastSettlement = null;
		foreach ($types as $type) {
			$byType[$type->value] = 0.0;
			foreach ($this->income->findByYearAndMonthAndBankAccountType($year, $month, $type) as $record) {
				if ($record->getCurrency() !== CurrencyEnum::CZK) {
					throw new McpInvalidInputException('Unable to sum non-CZK bank income.');
				}

				if ($section === 'transactions') {
					$records[] = $record;
					continue;
				}

				$account = $record->getBankAccount();
				$id = $account->getId()->toString();
				$accounts[$id] ??= [
					'name' => $account->getFormattedName(),
					'accountType' => $type->value,
					'amount' => 0.0,
					'count' => 0,
				];
				$accounts[$id]['amount'] += $record->getAmount();
				$accounts[$id]['count']++;
				$byType[$type->value] += $record->getAmount();
				$number = $record->getDate()->getMonth();
				$months[$number] ??= ['month' => $number, 'amount' => 0.0, 'count' => 0];
				$months[$number]['amount'] += $record->getAmount();
				$months[$number]['count']++;
				$lastSettlement = max($lastSettlement, $record->getSettlementDate());
			}
		}

		$context = [
			'generatedAt' => $now->format(DATE_ATOM),
			'year' => $year,
			'month' => $month,
			'accountType' => $accountType,
			'currency' => 'CZK',
			'section' => $section,
		];
		if ($section === 'transactions') {
			usort($records, static function (BankIncome $a, BankIncome $b): int {
				$date = $b->getDate() <=> $a->getDate();
				return $date !== 0 ? $date : strcmp($a->getId()->toString(), $b->getId()->toString());
			});
			$page = ReportInput::page($records, $offset);
			$page['items'] = array_map(static fn (BankIncome $record): array => [
				'settled' => $record->getSettlementDate()?->format('Y-m-d'),
				'account' => $record->getBankAccount()->getFormattedName(),
				'accountType' => $record->getBankAccount()->getType()->value,
				'type' => $record->getBankTransactionType()->value,
				'amount' => $record->getAmount(),
				'updatedAt' => $record->getUpdatedAt()->format(DATE_ATOM),
			], $page['items']);
			return $context + $page;
		}

		ksort($months);
		return [
			...$context,
			'total' => array_sum($byType),
			'totalCount' => array_sum(array_column($accounts, 'count')),
			'lastSettlementDate' => $lastSettlement?->format('Y-m-d'),
			'byAccountType' => $byType,
			'accounts' => array_values($accounts),
			'months' => array_values($months),
		];
	}

}
