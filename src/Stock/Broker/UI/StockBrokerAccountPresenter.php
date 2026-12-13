<?php

declare(strict_types = 1);

namespace App\Stock\Broker\UI;

use App\Stock\Broker\StockBrokerAccountFacade;
use App\Stock\Broker\StockBrokerAccountRepository;
use App\UI\Base\BaseAdminPresenter;
use App\UI\Control\Datagrid\Datagrid;
use App\UI\Control\Form\AdminForm;
use App\UI\FlashMessage\FlashMessageType;
use Ramsey\Uuid\Uuid;

/**
 * @property-read StockBrokerAccountTemplate $template
 */
class StockBrokerAccountPresenter extends BaseAdminPresenter
{

	public function __construct(
		private readonly StockBrokerAccountGridFactory $gridFactory,
		private readonly StockBrokerAccountFormFactory $formFactory,
		private readonly StockBrokerAccountRepository $repository,
		private readonly StockBrokerAccountFacade $facade,
	)
	{
		parent::__construct();
	}

	public function renderDefault(): void
	{
		$this->template->heading = 'Brokerské účty';
	}

	public function renderEdit(string|null $id): void
	{
		if ($id === null) {
			$this->template->heading = 'Přidání brokerského účtu';
			return;
		}

		$account = $this->repository->getById($this->processParameterRequiredUuid());
		$this->template->heading = sprintf('Úprava brokerského účtu %s', $account->getDisplayLabel());
	}

	public function handleDelete(string $id): void
	{
		$this->facade->delete(Uuid::fromString($id));
		$this->flashMessage('Brokerský účet byl odstraněn.', FlashMessageType::SUCCESS);
		$this->redirect('StockBrokerAccount:default');
	}

	protected function createComponentStockBrokerAccountGrid(): Datagrid
	{
		return $this->gridFactory->create();
	}

	protected function createComponentStockBrokerAccountForm(): AdminForm
	{
		$id = $this->processParameterUuid();

		return $this->formFactory->create($id, function () use ($id): void {
			$this->flashMessage(
				$id === null
					? 'Brokerský účet byl úspěšně vytvořen.'
					: 'Brokerský účet byl úspěšně upraven.',
				FlashMessageType::SUCCESS,
			);
			$this->redirect('StockBrokerAccount:default');
		});
	}

}
