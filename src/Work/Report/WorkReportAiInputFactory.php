<?php

declare(strict_types = 1);

namespace App\Work\Report;

use DateTimeZone;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Utils\Strings;

/**
 * @phpstan-type AiReference array{
 *     type: string,
 *     iid: int,
 *     title: string|null,
 *     state: string|null,
 *     description: string|null,
 *     referencedNotes: list<string>
 * }
 * @phpstan-type AiEntry array{
 *     id: int,
 *     date: string,
 *     hours: float,
 *     task: string,
 *     notes: string,
 *     references: list<AiReference>
 * }
 * @phpstan-type AiProject array{
 *     id: int,
 *     name: string,
 *     clientName: string,
 *     isInternal: bool,
 *     hours: float,
 *     entries: list<AiEntry>
 * }
 * @phpstan-type AiPeriodContext array{
 *     daysCovered: int,
 *     isSingleDay: bool,
 *     fromWeekday: string,
 *     toWeekday: string,
 *     isPreviousCalendarDay: bool
 * }
 * @phpstan-type AiInput array{
 *     reportDate: string,
 *     period: array{from: string, to: string, timezone: string},
 *     periodContext: AiPeriodContext,
 *     sourceStatus: string,
 *     projects: list<AiProject>
 * }
 * @phpstan-import-type WorkReportData from WorkReportBuilder
 */
class WorkReportAiInputFactory
{

	private const int DESCRIPTION_LIMIT = 500;

	private const int NOTE_LIMIT = 350;

	private const int MAX_REFERENCED_NOTES = 3;

	public function __construct(private readonly WorkReportSanitizer $sanitizer)
	{
	}

	/** @param WorkReportData $data
	 * @return AiInput
	 */
	public function create(array $data): array
	{
		$data = $this->sanitizer->sanitizeData($data);
		$items = [];
		foreach ($data['gitlabItems'] as $item) {
			$notesById = [];
			foreach ($item['notes'] as $note) {
				if ($note['body'] === null) {
					continue;
				}

				$cleanedNote = $this->cleanExcerpt($note['body'], self::NOTE_LIMIT);
				if ($cleanedNote !== '') {
					$notesById[$note['id']] = $cleanedNote;
				}
			}

			$description = $item['description'] === null
				? null
				: $this->cleanExcerpt($item['description'], self::DESCRIPTION_LIMIT);
			$items[$item['key']] = [
				'type' => $item['type'] === 'merge_requests' ? 'MR' : 'Issue',
				'iid' => $item['iid'],
				'title' => $item['title'] === null ? null : $this->cleanText($item['title'], 300),
				'state' => $item['state'] === null ? null : $this->cleanText($item['state'], 30),
				'description' => $description === '' ? null : $description,
				'notesById' => $notesById,
			];
		}

		$projects = [];
		foreach ($data['projects'] as $project) {
			$entries = [];
			foreach ($project['entries'] as $entry) {
				$references = [];
				foreach ($entry['gitlabReferences'] as $reference) {
					$key = $reference['key'];
					if (!isset($items[$key])) {
						continue;
					}

					$item = $items[$key];
					$references[$key] ??= [
						'type' => $item['type'],
						'iid' => $item['iid'],
						'title' => $item['title'],
						'state' => $item['state'],
						'description' => $item['description'],
						'referencedNotes' => [],
					];

					if (
						$reference['noteId'] !== null
						&& isset($item['notesById'][$reference['noteId']])
						&& count($references[$key]['referencedNotes']) < self::MAX_REFERENCED_NOTES
					) {
						$noteText = $item['notesById'][$reference['noteId']];
						if (!in_array($noteText, $references[$key]['referencedNotes'], true)) {
							$references[$key]['referencedNotes'][] = $noteText;
						}
					}
				}

				$entries[] = [
					'id' => $entry['id'],
					'date' => $entry['date'],
					'hours' => $entry['hours'],
					'task' => $this->cleanText($entry['task']['name'], 100),
					'notes' => $this->cleanText($entry['notes'] ?? '', 1000),
					'references' => array_values($references),
				];
			}

			usort(
				$entries,
				static fn (array $left, array $right): int => [$right['hours'], $left['id']] <=> [$left['hours'], $right['id']],
			);

			$projectName = $this->cleanText($project['name'], 200);
			$projects[] = [
				'id' => $project['id'],
				'name' => $projectName,
				'clientName' => $this->cleanText($project['client']['name'], 120),
				'isInternal' => WorkReportBuilder::isInternalProjectName($projectName),
				'hours' => $project['hours'],
				'entries' => $entries,
			];
		}

		usort(
			$projects,
			static fn (array $left, array $right): int => [$left['isInternal'], $right['hours'], $left['id']]
				<=> [$right['isInternal'], $left['hours'], $right['id']],
		);

		return [
			'reportDate' => $data['reportDate'],
			'period' => $data['period'],
			'periodContext' => $this->createPeriodContext($data['reportDate'], $data['period']),
			'sourceStatus' => $data['status'],
			'projects' => $projects,
		];
	}

	public function cleanText(string $text, int $limit = 450): string
	{
		return Strings::truncate(trim($this->cleanSanitized($text)), $limit);
	}

	private function cleanExcerpt(string $text, int $limit): string
	{
		$normalized = Strings::replace($this->cleanSanitized($text), '~\s+~u', ' ');
		return Strings::truncate(trim($normalized), $limit);
	}

	private function cleanSanitized(string $text): string
	{
		$text = $this->sanitizer->sanitize($text);
		$text = Strings::replace($text, '~\b(?:https?://|www\.)[^\s<>"\']+~i', '[odkaz vynechán]');
		return Strings::replace($text, '~\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b~i', '[email vynechán]');
	}

	/**
	 * @param array{from: string, to: string, timezone: string} $period
	 * @return AiPeriodContext
	 */
	private function createPeriodContext(string $reportDate, array $period): array
	{
		$timezone = new DateTimeZone($period['timezone']);
		$from = new ImmutableDateTime($period['from'], $timezone);
		$to = new ImmutableDateTime($period['to'], $timezone);
		$diffDays = $from->diff($to)->days;
		$daysCovered = is_int($diffDays) ? max(1, $diffDays + 1) : 1;
		$isSingleDay = $period['from'] === $period['to'];
		$isPreviousCalendarDay = $isSingleDay && $from->modify('+1 day')->format('Y-m-d') === $reportDate;

		return [
			'daysCovered' => $daysCovered,
			'isSingleDay' => $isSingleDay,
			'fromWeekday' => $from->format('l'),
			'toWeekday' => $to->format('l'),
			'isPreviousCalendarDay' => $isPreviousCalendarDay,
		];
	}

}
