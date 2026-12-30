<?php

declare(strict_types = 1);

namespace App\Stock\Dividend\Downloader\Json;

use App\Asset\Price\Downloader\JsonDataFolderService;
use App\Notification\NotificationChannelEnum;
use App\Notification\NotificationFacade;
use App\Notification\NotificationTypeEnum;
use App\Stock\Asset\Download\StockAssetDataImportGuard;
use App\Stock\Asset\Download\StockAssetDataType;
use App\Stock\Asset\Download\StockAssetDownloadFiles;
use App\Stock\Asset\StockAssetRepository;
use App\Stock\Dividend\Downloader\StockAssetDividendDownloader;
use App\Stock\Dividend\Downloader\StockAssetDividendDownloaderDTO;
use App\Stock\Dividend\StockAssetDividend;
use App\Stock\Dividend\StockAssetDividendRepository;
use App\Stock\Price\Downloader\Json\JsonDataSourceProviderFacade;
use App\System\SystemValueEnum;
use App\System\SystemValueFacade;
use App\UI\Filter\CurrencyFilter;
use Doctrine\ORM\EntityManagerInterface;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use stdClass;
use const PREG_SET_ORDER;

class StockAssetJsonDividendDownloader implements StockAssetDividendDownloader
{

	private const DIVIDEND_PATTERN = '/([A-Za-z]+)\s+(\d{1,2}),\s+(\d{4})\s+(\d+(\.\d{1,6})?)\s+Dividend/';

	public function __construct(
		private JsonDataFolderService $jsonDataFolderService,
		private StockAssetRepository $stockAssetRepository,
		private StockAssetDividendRepository $stockAssetDividendRepository,
		private DatetimeFactory $datetimeFactory,
		private EntityManagerInterface $entityManager,
		private LoggerInterface $logger,
		private SystemValueFacade $systemValueFacade,
		private NotificationFacade $notificationFacade,
		private StockAssetDataImportGuard $importGuard,
	)
	{

	}

	public function downloadDividendRecords(StockAssetDownloadFiles|null $download = null): void
	{
		$folders = $download->folders ?? $this->jsonDataFolderService;
		$file = $folders->getResultsFolder() . JsonDataSourceProviderFacade::STOCK_ASSET_DIVIDENDS_FILENAME;
		$download?->validate(JsonDataSourceProviderFacade::STOCK_ASSET_DIVIDENDS_FILENAME);

		if (file_exists($file) === false) {
			return;
		}

		$parsedJson = Json::decode(FileSystem::read($file));
		assert(is_array($parsedJson));

		$now = $this->datetimeFactory->createNow();

		/** @var object{id: string, currency: string, textContent: string, html: string}&stdClass $parsedStockAsset */
		foreach ($parsedJson as $parsedStockAsset) {
			$stockAsset = $this->stockAssetRepository->getById(Uuid::fromString($parsedStockAsset->id));

			preg_match_all(
				self::DIVIDEND_PATTERN,
				$parsedStockAsset->textContent,
				$matches,
				PREG_SET_ORDER,
			);

			$values = [];

			foreach ($matches as $match) {
				$date = DatetimeFactory::createFromFormat(
					sprintf('%s %s %s', $match[1], $match[2], $match[3]),
					'M d Y',
				)->setTime(0, 0);

				$values[] = new StockAssetDividendDownloaderDTO(
					$date,
					null,
					$date,
					$stockAsset->getCurrency(),
					$stockAsset->getCurrency()->processFromWeb($this->processPrice($match[4])),
				);
			}

			if (
				isset($parsedStockAsset->dividendRowsCount)
				&& $parsedStockAsset->dividendRowsCount !== count($values)
			) {
				throw new RuntimeException('Dividend history contains unparsed records.');
			}

			if ($values === [] && (($parsedStockAsset->dividendsChecked ?? false) !== true
				|| ($parsedStockAsset->dividendRowsCount ?? null) !== 0)) {
				throw new RuntimeException('Dividend result does not contain a verified dividend history.');
			}

			$downloadedAt = StockAssetDownloadFiles::downloadedAt($parsedStockAsset, $now);
			$pendingNotifications = [];
			$this->importGuard->import(
				$stockAsset,
				StockAssetDataType::DIVIDENDS,
				$downloadedAt,
				function () use ($stockAsset, $values, $now, $downloadedAt, &$pendingNotifications): void {
					foreach ($values as $value) {
						if ($this->stockAssetDividendRepository->findOneByStockAssetExDate(
							$stockAsset,
							$value->getExDate(),
						) !== null) {
							continue;
						}

						$this->logger->info(sprintf('new dividend for stock asset %s', $stockAsset->getName()));

						$this->entityManager->persist(
							new StockAssetDividend(
								$stockAsset,
								$value->getExDate(),
								$value->getPaymentDate(),
								$value->getDeclarationDate(),
								$stockAsset->getCurrency(),
								$value->getAmount(),
								$now,
							),
						);

						$pendingNotifications[] = $this->notificationFacade->createPending(
							NotificationTypeEnum::NEW_DIVIDEND,
							[NotificationChannelEnum::DISCORD, NotificationChannelEnum::DESKTOP],
							sprintf(
								"**Nová dividenda společnosti %s** \n\n vyplaceno na akcii **%s**",
								$stockAsset->getName(),
								CurrencyFilter::format(
									$value->getAmount(),
									$stockAsset->getCurrency(),
								),
							),
						);
					}

					$this->entityManager->flush();
					$stockAsset->markDividendsChecked($downloadedAt);
				},
			);

			foreach ($pendingNotifications as $notification) {
				$this->notificationFacade->publish($notification);
			}
		}

		$processedFile = sprintf(
			'%s%s-%s',
			$folders->getParsedResultsFolder(),
			$now->getTimestamp(),
			JsonDataSourceProviderFacade::STOCK_ASSET_DIVIDENDS_FILENAME,
		);

		FileSystem::copy($file, $processedFile);
		FileSystem::delete($file);

		if ($download === null) {
			$this->systemValueFacade->updateValue(
				SystemValueEnum::DIVIDENDS_UPDATED_COUNT,
				intValue: count($parsedJson),
			);
		}

		if ($download === null) {
			$this->systemValueFacade->updateValue(
				SystemValueEnum::DIVIDENDS_UPDATED_AT,
				datetimeValue: $now,
			);
		}
	}

	private function processPrice(string $price): float
	{
		return (float) preg_replace('/[^0-9.]/', '', $price);
	}

}
