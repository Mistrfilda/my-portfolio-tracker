<?php

declare(strict_types = 1);

namespace App\Stock\Dividend\Forecast\UI\Control;

use App\Currency\CurrencyConversionFacade;
use App\Currency\CurrencyEnum;
use App\JobRequest\JobRequestFacade;
use App\JobRequest\JobRequestTypeEnum;
use App\Stock\Dividend\Forecast\StockAssetDividendForecast;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastCashflowProvider;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastRepository;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastTotals;
use App\UI\Base\BaseControl;
use App\UI\FlashMessage\FlashMessageType;
use Nette\Application\BadRequestException;
use Nette\Application\UI\Form;
use Nette\Application\UI\Multiplier;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

/**
 * @property-read StockAssetDividendForecastDetailControlTemplate $template
 */
class StockAssetDividendForecastDetailControl extends BaseControl
{

	private StockAssetDividendForecast $stockAssetDividendForecast;

	public function __construct(
		UuidInterface $forecastId,
		private StockAssetDividendForecastRepository $stockAssetDividendForecastRepository,
		private CurrencyConversionFacade $currencyConversionFacade,
		private StockAssetDividendForecastCashflowProvider $stockAssetDividendForecastCashflowProvider,
		private JobRequestFacade $jobRequestFacade,
		private StockAssetDividendForecastItemValuesFormFactory $stockAssetDividendForecastItemValuesFormFactory,
	)
	{
		$this->stockAssetDividendForecast = $this->stockAssetDividendForecastRepository->getById($forecastId);
	}

	public function handleRecalculate(string $id): void
	{
		if (!$this->stockAssetDividendForecast->getId()->equals(Uuid::fromString($id))) {
			throw new BadRequestException('Forecast does not match the current detail.');
		}

		$this->jobRequestFacade->addToQueue(
			JobRequestTypeEnum::STOCK_ASSET_DIVIDEND_FORECAST_RECALCULATE,
			['id' => $id],
		);
		$this->presenter->flashMessage('Přepočtení bylo zařazeno do fronty', FlashMessageType::SUCCESS);
		$this->presenter->redirect('this');
	}

	public function render(): void
	{
		$this->template->forecast = $this->stockAssetDividendForecast;
		$this->template->records = $this->stockAssetDividendForecast->getRecords();
		$this->template->czkCurrency = CurrencyEnum::CZK;
		$this->template->cashflowMonths = $this->stockAssetDividendForecastCashflowProvider->getMonths(
			$this->stockAssetDividendForecast,
		);

		$totals = new StockAssetDividendForecastTotals(
			$this->stockAssetDividendForecast,
			$this->currencyConversionFacade,
		);
		$this->template->totalsByCurrency = $totals->totalsByCurrency;
		$this->template->czkTotalAlreadyReceived = $totals->czkTotalAlreadyReceived;
		$this->template->czkTotalRemaining = $totals->czkTotalRemaining;
		$this->template->czkTotalYear = $totals->czkTotalYear;
		$this->template->czkTotalAlreadyReceivedBeforeTax = $totals->czkTotalAlreadyReceivedBeforeTax;
		$this->template->czkTotalRemainingBeforeTax = $totals->czkTotalRemainingBeforeTax;
		$this->template->czkTotalYearBeforeTax = $totals->czkTotalYearBeforeTax;

		$this->template->setFile(__DIR__ . '/StockAssetDividendForecastDetailControl.latte');
		$this->template->render();
	}

	/**
	 * @return Multiplier<Form>
	 */
	protected function createComponentStockAssetDividendForecastItemValuesForm(): Multiplier
	{
		$onSuccess = function (string $id): void {
			$this->jobRequestFacade->addToQueue(
				JobRequestTypeEnum::STOCK_ASSET_DIVIDEND_FORECAST_RECALCULATE,
				['id' => $id],
			);
			$this->getPresenter()->flashMessage('Uloženo', FlashMessageType::SUCCESS);
			$this->getPresenter()->redirect('this');
		};

		return new Multiplier(function (string $id) use ($onSuccess): Form {
			$id = Uuid::fromString(str_replace('_', '-', $id));
			return $this->stockAssetDividendForecastItemValuesFormFactory->create(
				$id,
				$onSuccess,
				$this->stockAssetDividendForecast->getId(),
			);
		});
	}

}
