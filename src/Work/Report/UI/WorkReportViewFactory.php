<?php

declare(strict_types = 1);

namespace App\Work\Report\UI;

use App\Work\GitLab\GitLabReferenceExtractor;
use App\Work\Report\WorkReportAiSummaryGenerator;
use App\Work\Report\WorkReportBuilder;
use App\Work\Report\WorkReportSanitizer;
use DateTimeZone;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Utils\Strings;

/**
 * @phpstan-import-type WorkReportData from WorkReportBuilder
 * @phpstan-import-type AiSummary from WorkReportAiSummaryGenerator
 * @phpstan-import-type ViewAiSource from WorkReportView
 * @phpstan-import-type ViewAiSummary from WorkReportView
 */
class WorkReportViewFactory
{

	public function __construct(
		private readonly GitLabReferenceExtractor $referenceExtractor,
		private readonly WorkReportSanitizer $sanitizer,
	)
	{
	}

	/** @param WorkReportData $data */
	public function create(array $data): WorkReportView
	{
		$data = $this->sanitizer->sanitizeData($data);
		$timezone = new DateTimeZone($data['period']['timezone']);
		$context = [];
		foreach ($data['gitlabItems'] as $item) {
			$label = ($item['type'] === 'merge_requests' ? 'MR !' : 'Issue #') . $item['iid'];
			$stateKey = match ($item['state']) {
				'opened', 'closed', 'merged', 'locked' => $item['state'],
				default => 'unavailable',
			};
			$context[$item['key']] = [
				'item' => $item,
				'label' => $label,
				'title' => $item['title'] ?? $item['projectPath'] . ' · ' . $label,
				'state' => match ($item['state']) {
					'opened' => 'Otevřeno',
					'closed' => 'Uzavřeno',
					'merged' => 'Sloučeno',
					'locked' => 'Uzamčeno',
					default => $item['state'] ?? 'Nedostupné',
				},
				'stateKey' => $stateKey,
			];
		}

		$projects = [];
		$entrySources = [];
		foreach ($data['projects'] as $project) {
			$entries = [];
			$topics = [];
			$tasks = [];
			foreach ($project['entries'] as $entry) {
				$references = [];
				$taskReferences = [];
				foreach ($entry['gitlabReferences'] as $reference) {
					$item = $context[$reference['key']] ?? null;
					if ($item === null) {
						continue;
					}

					$references[] = [
						'title' => $item['title'],
						'label' => $item['label'] . ($reference['noteId'] === null ? '' : ' · komentář'),
						'url' => $item['item']['url'] . ($reference['noteId'] === null ? '' : '#note_' . $reference['noteId']),
						'state' => $item['state'],
						'stateKey' => $item['stateKey'],
					];
					$topics[] = $item['title'];
					$taskReferences[$reference['key']] = [
						'title' => $item['title'],
						'label' => $item['label'],
						'url' => $item['item']['url'],
						'state' => $item['state'],
						'stateKey' => $item['stateKey'],
					];
				}

				$notes = $this->removeResolvedUrls($entry['notes'] ?? '', array_keys($context));
				if ($references === []) {
					$topics[] = $notes !== '' ? $notes : $entry['task']['name'];
				}

				ksort($taskReferences);
				$taskKey = $taskReferences === []
					? 'harvest:' . $entry['task']['id'] . ':' . ($notes !== '' ? $notes : $entry['task']['name'])
					: 'gitlab:' . implode('|', array_keys($taskReferences));
				$tasks[$taskKey] ??= [
					'title' => $notes !== '' ? $notes : $entry['task']['name'],
					'notes' => [],
					'hours' => 0.0,
					'entryCount' => 0,
					'references' => array_values($taskReferences),
				];
				if ($notes !== '' && !in_array($notes, $tasks[$taskKey]['notes'], true)) {
					$tasks[$taskKey]['notes'][] = $notes;
				}

				$tasks[$taskKey]['hours'] = round($tasks[$taskKey]['hours'] + $entry['hours'], 4);
				$tasks[$taskKey]['entryCount']++;

				$entrySources[$entry['id']] = $this->createEntrySource(
					$entry['id'],
					$project['name'],
					$notes !== '' ? $notes : $entry['task']['name'],
					array_values($taskReferences),
				);

				$entries[] = [
					'id' => $entry['id'],
					'date' => new ImmutableDateTime($entry['date'], $timezone),
					'hours' => $entry['hours'],
					'taskName' => $entry['task']['name'],
					'notes' => $notes,
					'sourceNotes' => $entry['notes'],
					'isRunning' => $entry['isRunning'],
					'references' => $references,
				];
			}

			$tasks = array_values($tasks);
			usort($tasks, static fn (array $left, array $right): int => $right['hours'] <=> $left['hours']);

			$projects[] = [
				'name' => $project['name'],
				'clientName' => $project['client']['name'],
				'isInternal' => WorkReportBuilder::isInternalProjectName($project['name']),
				'hours' => $project['hours'],
				'topics' => array_values(array_unique($topics)),
				'tasks' => $tasks,
				'entries' => $entries,
			];
		}

		usort(
			$projects,
			static fn (array $left, array $right): int => [$left['isInternal'], $right['hours']]
				<=> [$right['isInternal'], $left['hours']],
		);
		$summary = $data['aiSummary'] ?? null;
		$aiSummary = $summary === null ? null : $this->createAiSummaryView($summary, $timezone, $entrySources);

		return new WorkReportView(
			new ImmutableDateTime($data['reportDate'], $timezone),
			new ImmutableDateTime($data['period']['from'], $timezone),
			new ImmutableDateTime($data['period']['to'], $timezone),
			(new ImmutableDateTime($data['generatedAt']))->setTimezone($timezone),
			$data['totals']['hours'],
			$data['totals']['entryCount'],
			$data['status'] !== 'complete',
			$projects,
			array_values($context),
			$data['warnings'],
			$aiSummary,
		);
	}

	/**
	 * @param AiSummary $summary
	 * @param array<int, ViewAiSource> $entrySources
	 * @return ViewAiSummary
	 */
	private function createAiSummaryView(array $summary, DateTimeZone $timezone, array $entrySources): array
	{
		$highlights = [];
		$sourceGroups = [];
		$referencedIds = [];
		foreach ($summary['highlights'] ?? [] as $highlight) {
			$sources = $this->resolveSources($highlight['entryIds'], $entrySources);
			foreach ($sources as $source) {
				$referencedIds[$source['entryId']] = true;
			}

			$highlights[] = [
				'project' => $highlight['project'],
				'text' => $highlight['text'],
				'sources' => $sources,
			];
			$sourceGroups[] = [
				'label' => $highlight['project'],
				'sources' => $sources,
			];
		}

		$minorWork = null;
		if (isset($summary['minorWork'])) {
			$sources = $this->resolveSources($summary['minorWork']['entryIds'], $entrySources);
			foreach ($sources as $source) {
				$referencedIds[$source['entryId']] = true;
			}

			$minorWork = [
				'text' => $summary['minorWork']['text'],
				'sources' => $sources,
			];
			$sourceGroups[] = [
				'label' => 'Menší zásahy',
				'sources' => $sources,
			];
		}

		$bullets = [];
		foreach ($summary['bullets'] as $index => $bullet) {
			$sources = $this->resolveSources($bullet['entryIds'], $entrySources);
			$bullets[] = [
				'text' => $bullet['text'],
				'entryIds' => $bullet['entryIds'],
				'sources' => $sources,
			];
			if ($highlights === []) {
				foreach ($sources as $source) {
					$referencedIds[$source['entryId']] = true;
				}

				$sourceGroups[] = [
					'label' => 'Bod ' . ($index + 1),
					'sources' => $sources,
				];
			}
		}

		$intro = $summary['intro'] ?? null;
		$copyText = $this->buildCopyText($intro, $highlights, $minorWork, $bullets);

		return [
			'status' => $summary['status'],
			'model' => $summary['model'],
			'generatedAt' => (new ImmutableDateTime($summary['generatedAt']))->setTimezone($timezone),
			'intro' => $intro,
			'highlights' => $highlights,
			'minorWork' => $minorWork,
			'bullets' => $bullets,
			'sourceGroups' => $sourceGroups,
			'sourceCount' => count($referencedIds),
			'copyText' => $copyText,
		];
	}

	/**
	 * @param list<array{title: string, label: string, url: string, state: string, stateKey: string}> $references
	 * @return ViewAiSource
	 */
	private function createEntrySource(
		int $entryId,
		string $projectName,
		string $fallbackLabel,
		array $references,
	): array
	{
		if ($references !== []) {
			return [
				'entryId' => $entryId,
				'label' => implode(', ', array_column($references, 'label')),
				'title' => $projectName . ' · ' . implode(' / ', array_column($references, 'title')),
			];
		}

		$normalized = Strings::replace($fallbackLabel, '~\s+~u', ' ');
		return [
			'entryId' => $entryId,
			'label' => Strings::truncate(trim($normalized), 42),
			'title' => $projectName . ' · ' . trim($normalized),
		];
	}

	/**
	 * @param list<int> $entryIds
	 * @param array<int, ViewAiSource> $entrySources
	 * @return list<ViewAiSource>
	 */
	private function resolveSources(array $entryIds, array $entrySources): array
	{
		$sources = [];
		foreach ($entryIds as $entryId) {
			$sources[] = $entrySources[$entryId] ?? [
				'entryId' => $entryId,
				'label' => 'Harvest #' . $entryId,
				'title' => 'Harvest #' . $entryId,
			];
		}

		return $sources;
	}

	/**
	 * @param list<array{project: string, text: string, sources: list<ViewAiSource>}> $highlights
	 * @param array{text: string, sources: list<ViewAiSource>}|null $minorWork
	 * @param list<array{text: string, entryIds: list<int>, sources: list<ViewAiSource>}> $bullets
	 */
	private function buildCopyText(
		string|null $intro,
		array $highlights,
		array|null $minorWork,
		array $bullets,
	): string
	{
		if ($highlights !== []) {
			$parts = [];
			if ($intro !== null && $intro !== '') {
				$parts[] = $intro;
			}

			$lines = [];
			foreach ($highlights as $highlight) {
				$lines[] = '- ' . $highlight['project'] . ': ' . $highlight['text'];
			}

			$parts[] = implode("\n", $lines);
			if ($minorWork !== null) {
				$parts[] = 'Menší zásahy: ' . $minorWork['text'];
			}

			return implode("\n\n", $parts);
		}

		return implode(
			"\n",
			array_map(static fn (array $bullet): string => '- ' . $bullet['text'], $bullets),
		);
	}

	/** @param list<string> $resolvedKeys */
	private function removeResolvedUrls(string $notes, array $resolvedKeys): string
	{
		return trim((string) preg_replace_callback(
			'~https://gitlab\.com/[^\s<>"\']+~i',
			function (array $match) use ($resolvedKeys): string {
				$reference = $this->referenceExtractor->extract($match[0])[0] ?? null;
				return $reference !== null && in_array($reference->getKey(), $resolvedKeys, true) ? '' : $match[0];
			},
			$notes,
		), " \t\n\r\0\x0B-()[]");
	}

}
