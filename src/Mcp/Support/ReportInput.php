<?php

declare(strict_types = 1);

namespace App\Mcp\Support;

final class ReportInput
{

	private const int PAGE_SIZE = 20;

	public static function period(int|null $year, int|null $month = null): void
	{
		if ($year !== null && ($year < 2020 || $year > 2100)) {
			throw new McpInvalidInputException('year must be between 2020 and 2100.');
		}

		if ($month !== null && ($month < 1 || $month > 12 || $year === null)) {
			throw new McpInvalidInputException('month must be between 1 and 12 and requires a year.');
		}
	}

	public static function bankSection(string $section, int $offset): void
	{
		if (!in_array($section, ['summary', 'transactions'], true)) {
			throw new McpInvalidInputException('section must be summary or transactions.');
		}

		if ($offset < 0 || ($section === 'summary' && $offset !== 0)) {
			throw new McpInvalidInputException('Use a non-negative offset only for transactions.');
		}
	}

	/**
	 * @template T
	 * @param array<T> $items
	 * @return array{totalCount: int, offset: int, nextOffset: int|null, items: list<T>}
	 */
	public static function page(array $items, int $offset): array
	{
		if ($offset < 0) {
			throw new McpInvalidInputException('offset must be non-negative.');
		}

		$count = count($items);
		return [
			'totalCount' => $count,
			'offset' => $offset,
			'nextOffset' => $offset + self::PAGE_SIZE < $count ? $offset + self::PAGE_SIZE : null,
			'items' => array_values(array_slice($items, $offset, self::PAGE_SIZE)),
		];
	}

}
