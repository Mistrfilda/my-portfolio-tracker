<?php

declare(strict_types = 1);

namespace App\Work\Report\UI;

use App\Gotenberg\GotenbergPdfDocumentRenderer;
use App\Gotenberg\GotenbergPdfService;
use App\UI\Base\BaseAdminPresenter;
use App\UI\Control\Datagrid\Datagrid;
use App\UI\FlashMessage\FlashMessageType;
use App\UI\Response\PdfResponse;
use App\Utils\TypeValidator;
use App\Work\Report\WorkReport;
use App\Work\Report\WorkReportFacade;
use App\Work\Report\WorkReportRepository;
use Nette\Application\UI\Form;
use Ramsey\Uuid\Uuid;

/** @property-read WorkReportTemplate $template */
class WorkReportPresenter extends BaseAdminPresenter
{

	private WorkReport|null $currentReport = null;

	public function __construct(
		private readonly WorkReportRepository $repository,
		private readonly WorkReportViewFactory $viewFactory,
		private readonly WorkReportGridFactory $gridFactory,
		private readonly GotenbergPdfDocumentRenderer $pdfRenderer,
		private readonly GotenbergPdfService $pdfService,
		private readonly WorkReportFacade $facade,
	)
	{
		parent::__construct();
	}

	public function renderDefault(): void
	{
		$this->getHttpResponse()->setHeader('Cache-Control', 'private, no-store');
		$this->template->heading = 'Pracovní přehledy';
	}

	public function actionDetail(string $id): void
	{
		$this->currentReport = $this->getReport($id);
	}

	public function renderDetail(string $id): void
	{
		$this->prepareReport($this->currentReport ?? $this->getReport($id));
		$this->template->heading = 'Pracovní přehled';
	}

	public function actionDownloadPdf(string $id): void
	{
		$report = $this->getReport($id);
		$this->setLayout(false);
		$this->prepareReport($report);
		$html = $this->template->renderToString(__DIR__ . '/templates/WorkReport.pdf.latte');
		$title = 'Pracovní přehled - ' . $report->getReportDate()->format('d. m. Y');
		$pdf = $this->pdfService->convertHtml($this->pdfRenderer->render($title, $html));
		$this->sendResponse(new PdfResponse($pdf, 'work-report-' . $report->getReportDate()->format('Y-m-d') . '.pdf'));
	}

	protected function createComponentWorkReportGrid(): Datagrid
	{
		return $this->gridFactory->create();
	}

	protected function createComponentRegenerateAiSummaryForm(): Form
	{
		$form = new Form();
		$form->addSubmit('submit', 'Přegenerovat AI návrh');
		$form->onSuccess[] = function (): void {
			$report = $this->currentReport ?? $this->getReport(
				TypeValidator::validateString($this->getParameter('id')),
			);
			$updated = $this->facade->summarizeReport($report);
			$status = $updated->getData()['aiSummary']['status'] ?? null;
			match ($status) {
				'complete' => $this->flashMessage('AI návrh pro standup byl přegenerován.', FlashMessageType::SUCCESS),
				'skipped' => $this->flashMessage(
					'Přehled neobsahuje žádné Harvest záznamy pro AI návrh.',
					FlashMessageType::WARNING,
				),
				default => $this->flashMessage(
					'AI návrh se nepodařilo přegenerovat. Původní data přehledu zůstávají dostupná.',
					FlashMessageType::DANGER,
				),
			};
			$this->redirect('detail', ['id' => $report->getId()->toString()]);
		};

		return $form;
	}

	private function getReport(string $id): WorkReport
	{
		if (!Uuid::isValid($id)) {
			$this->error('Report not found.');
		}

		return $this->repository->findForCurrentAppAdmin(Uuid::fromString($id))
			?? $this->error('Report not found.');
	}

	private function prepareReport(WorkReport $report): void
	{
		$this->getHttpResponse()->setHeader('Cache-Control', 'private, no-store');
		$this->template->report = $report;
		$this->template->view = $this->viewFactory->create($report->getData());
	}

}
