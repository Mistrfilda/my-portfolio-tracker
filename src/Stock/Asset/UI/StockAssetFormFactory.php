<?php

declare(strict_types = 1);

namespace App\Stock\Asset\UI;

use App\Currency\CurrencyEnum;
use App\JobRequest\JobRequestFacade;
use App\Stock\Asset\Industry\StockAssetIndustryRepository;
use App\Stock\Asset\StockAsset;
use App\Stock\Asset\StockAssetExchange;
use App\Stock\Asset\StockAssetFacade;
use App\Stock\Asset\StockAssetRepository;
use App\Stock\Dividend\StockAssetDividendSourceEnum;
use App\Stock\Price\StockAssetPriceDownloaderEnum;
use App\Tax\Rules\TaxTreatyRateProvider;
use App\UI\Control\Form\AdminForm;
use App\UI\Control\Form\AdminFormFactory;
use App\Utils\TypeValidator;
use Nette\Forms\Form;
use Nette\Utils\ArrayHash;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\UuidInterface;
use Throwable;

class StockAssetFormFactory
{

	public function __construct(
		private AdminFormFactory $adminFormFactory,
		private JobRequestFacade $jobRequestFacade,
		private StockAssetFacade $stockAssetFacade,
		private StockAssetRepository $stockAssetRepository,
		private StockAssetIndustryRepository $stockAssetIndustryRepository,
		private LoggerInterface $logger,
		private readonly TaxTreatyRateProvider $treatyRateProvider,
	)
	{
	}

	/** @param callable(bool): void $onSuccess */
	public function create(UuidInterface|null $id, callable $onSuccess): AdminForm
	{
		$form = $this->adminFormFactory->create();

		$form->addText('name', 'Název akcie')
			->setRequired();

		$form->addSelect('industry', 'Industry', $this->stockAssetIndustryRepository->findPairs())
			->setPrompt(AdminForm::SELECT_PLACEHOLDER)
			->setRequired(false);

		$form->addText('ticker', 'Ticker')
			->setRequired();

		$form->addSelect(
			'currency',
			'Měna',
			CurrencyEnum::getOptionsForAdminSelect(),
		)
			->setPrompt(AdminForm::SELECT_PLACEHOLDER)
			->setRequired();

		$form->addSelect('exchange', 'Burza', StockAssetExchange::getOptionsForAdminSelect())
			->setPrompt(AdminForm::SELECT_PLACEHOLDER)
			->setRequired();

		$form->addSelect(
			'assetPriceDownloader',
			'Zdroj dat',
			StockAssetPriceDownloaderEnum::getOptionsForAdminSelect(),
		)
			->setPrompt(AdminForm::SELECT_PLACEHOLDER)
			->setRequired();

		$form->addText('isin', 'ISIN')->setNullable();

		$form->addSelect(
			'issuerTaxCountryCode',
			'Daňová rezidence emitenta',
			$this->treatyRateProvider->getCountryOptions(),
		)
			->setPrompt('Automaticky podle ISIN nebo burzy')
			->setRequired(false);

		$form->addSelect(
			'stockAssetDividendSource',
			'Zdroj dat pro dividendy',
			StockAssetDividendSourceEnum::getOptionsForAdminSelect(),
		)
			->setPrompt(AdminForm::SELECT_PLACEHOLDER)
			->setRequired(false);

		$form->addText('dividendTax', 'Dividendová sazba daně')
			->addRule(Form::Float)
			->setNullable()
			->setRequired(false);

		$form->addSelect(
			'brokerDividendCurrency',
			'Měna dividendy v brokerovi',
			CurrencyEnum::getOptionsForAdminSelect(),
		)
			->setPrompt(AdminForm::SELECT_PLACEHOLDER)
			->setRequired(false);

		$form->addCheckbox('shouldDownloadPrice', 'Aktualizovat cenu')
			->setDefaultValue(true);

		$form->addCheckbox('shouldDownloadValuation', 'Aktualizovat valuaci')
			->setDefaultValue(false);

		$form->addCheckbox('watchlist', 'Watchlist')
			->setDefaultValue(false);

		$form->onSuccess[] = function (Form $form) use ($id, $onSuccess): void {
			$values = $form->getValues(ArrayHash::class);
			assert($values instanceof ArrayHash);
			$issuerTaxCountryCode = TypeValidator::validateNullableString($values->issuerTaxCountryCode);
			$downloadQueueFailed = false;

			if ($id !== null) {
				$this->stockAssetFacade->update(
					$id,
					TypeValidator::validateString($values->name),
					StockAssetPriceDownloaderEnum::from(TypeValidator::validateString($values->assetPriceDownloader)),
					TypeValidator::validateString($values->ticker),
					StockAssetExchange::from(TypeValidator::validateString($values->exchange)),
					CurrencyEnum::from(TypeValidator::validateString($values->currency)),
					TypeValidator::validateNullableString($values->isin),
					$values->stockAssetDividendSource !== null ? StockAssetDividendSourceEnum::from(
						TypeValidator::validateString($values->stockAssetDividendSource),
					) : null,
					TypeValidator::validateNullableFloat($values->dividendTax),
					$values->brokerDividendCurrency !== null ? CurrencyEnum::from(
						TypeValidator::validateString($values->brokerDividendCurrency),
					) : null,
					TypeValidator::validateBool($values->shouldDownloadPrice),
					TypeValidator::validateBool($values->shouldDownloadValuation),
					TypeValidator::validateBool($values->watchlist),
					TypeValidator::validateNullableString($values->industry),
					$issuerTaxCountryCode,
				);
			} else {
				$asset = $this->stockAssetFacade->create(
					TypeValidator::validateString($values->name),
					StockAssetPriceDownloaderEnum::from(TypeValidator::validateString($values->assetPriceDownloader)),
					TypeValidator::validateString($values->ticker),
					StockAssetExchange::from(TypeValidator::validateString($values->exchange)),
					CurrencyEnum::from(TypeValidator::validateString($values->currency)),
					TypeValidator::validateNullableString($values->isin),
					$values->stockAssetDividendSource !== null ? StockAssetDividendSourceEnum::from(
						TypeValidator::validateString($values->stockAssetDividendSource),
					) : null,
					TypeValidator::validateNullableFloat($values->dividendTax),
					$values->brokerDividendCurrency !== null ? CurrencyEnum::from(
						TypeValidator::validateString($values->brokerDividendCurrency),
					) : null,
					TypeValidator::validateBool($values->shouldDownloadPrice),
					TypeValidator::validateBool($values->shouldDownloadValuation),
					TypeValidator::validateBool($values->watchlist),
					TypeValidator::validateNullableString($values->industry),
					$issuerTaxCountryCode,
				);
				if ($asset->shouldBeUpdated() || $asset->shouldDownloadValuation()) {
					try {
						$this->jobRequestFacade->addStockAssetDownloadToQueue($asset->getId()->toString());
					} catch (Throwable $exception) {
						$downloadQueueFailed = true;
						$this->logger->error('Stock was created but its download could not be queued.', [
							'assetId' => $asset->getId()->toString(),
							'exception' => $exception,
						]);
					}
				}
			}

			$onSuccess($downloadQueueFailed);
		};

		if ($id !== null) {
			$this->setDefaults($form, $this->stockAssetRepository->getById($id));
		}

		$form->addSubmit('submit', 'Uložit');

		return $form;
	}

	private function setDefaults(Form $form, StockAsset $stockAsset): void
	{
		$form->setDefaults([
			'name' => $stockAsset->getName(),
			'assetPriceDownloader' => $stockAsset->getAssetPriceDownloader()->value,
			'ticker' => $stockAsset->getTicker(),
			'exchange' => $stockAsset->getExchange()->value,
			'currency' => $stockAsset->getCurrency()->value,
			'isin' => $stockAsset->getIsin(),
			'issuerTaxCountryCode' => $stockAsset->getIssuerTaxCountryCode(),
			'stockAssetDividendSource' => $stockAsset->getStockAssetDividendSource()?->value,
			'dividendTax' => $stockAsset->getDividendTax(),
			'brokerDividendCurrency' => $stockAsset->getBrokerDividendCurrency()?->value,
			'shouldDownloadPrice' => $stockAsset->shouldBeUpdated(),
			'shouldDownloadValuation' => $stockAsset->shouldDownloadValuation(),
			'watchlist' => $stockAsset->isWatchlist(),
			'industry' => $stockAsset->getIndustry()?->getId(),
		]);
	}

}
