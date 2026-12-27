<?php

declare(strict_types = 1);

namespace App\Work\Report\Api;

use App\Work\Report\UI\WorkReportViewFactory;
use App\Work\Report\WorkReport;
use const DATE_ATOM;

final readonly class WorkReportSerializer
{

	public function __construct(private WorkReportViewFactory $views)
	{
	}

	/** @return array<string, mixed> */
	public function header(WorkReport $report): array
	{
		$data = $report->getData();
		return [
			'id' => $report->getId()->toString(),
			'date' => $report->getReportDate()->format('Y-m-d'),
			'updatedAt' => $report->getUpdatedAt()->format(DATE_ATOM),
			'partial' => $data['status'] !== 'complete',
			'hours' => $data['totals']['hours'],
			'entryCount' => $data['totals']['entryCount'],
			'projectCount' => $data['totals']['projectCount'],
		];
	}

	/** @return array<string, mixed> */
	public function detail(WorkReport $report): array
	{
		$view = $this->views->create($report->getData());
		$projects = [];
		foreach ($view->projects as $project) {
			$entries = [];
			foreach ($project['entries'] as $entry) {
				$references = [];
				foreach ($entry['references'] as $reference) {
					$references[] = $reference['label'] . ' · ' . $reference['title'] . ' · ' . $reference['state'];
				}

				$entries[] = [
					'date' => $entry['date']->format('Y-m-d'),
					'task' => $entry['taskName'],
					'notes' => $entry['notes'],
					'hours' => $entry['hours'],
					'running' => $entry['isRunning'],
					'references' => $references,
				];
			}

			$projects[] = [
				'name' => $project['name'],
				'client' => $project['clientName'],
				'hours' => $project['hours'],
				'entries' => $entries,
			];
		}

		return [
			'report' => $this->header($report),
			'from' => $view->from->format('Y-m-d'),
			'to' => $view->to->format('Y-m-d'),
			'standup' => ($view->aiSummary['status'] ?? null) === 'complete' ? $view->aiSummary['copyText'] : null,
			'warnings' => $view->warnings,
			'projects' => $projects,
		];
	}

}
