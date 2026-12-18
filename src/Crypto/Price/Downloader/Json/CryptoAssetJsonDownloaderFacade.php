<?php

declare(strict_types = 1);

namespace App\Crypto\Price\Downloader\Json;

use App\Asset\Price\Downloader\WebPriceParser;
use App\Crypto\Asset\CryptoAssetRepository;
use App\Crypto\Price\CryptoAssetPriceRecord;
use App\Crypto\Price\CryptoAssetPriceRecordRepository;
use App\Statistic\PortfolioStatisticCache;
use App\System\SystemValueEnum;
use App\System\SystemValueFacade;
use App\Utils\TypeValidator;
use Doctrine\ORM\EntityManagerInterface;
use Dom\HTMLDocument;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use Nette\Utils\Strings;
use Psr\Log\LoggerInterface;
use const LIBXML_NOERROR;

class CryptoAssetJsonDownloaderFacade
{

	public function __construct(
		private CryptoJsonDataSourceProviderFacade $cryptoJsonDataSourceProviderFacade,
		private CryptoAssetPriceRecordRepository $cryptoAssetPriceRecordRepository,
		private CryptoAssetRepository $cryptoAssetRepository,
		private EntityManagerInterface $entityManager,
		private DatetimeFactory $datetimeFactory,
		private LoggerInterface $logger,
		private SystemValueFacade $systemValueFacade,
		private readonly PortfolioStatisticCache $statisticCache,
	)
	{
	}

	/**
	 * @return array<CryptoAssetPriceRecord>
	 */
	public function processResults(): array
	{
		$results = [];

		$file = $this->cryptoJsonDataSourceProviderFacade->getCryptoTablePath();

		if (file_exists($file) === false) {
			$this->logger->warning('Crypto JSON file not found', ['file' => $file]);
			return [];
		}

		$parsedJson = Json::decode(FileSystem::read($file), forceArrays: true);
		assert(is_array($parsedJson));

		$today = $this->datetimeFactory->createToday();
		$now = $this->datetimeFactory->createNow();

		foreach ($parsedJson as $item) {
			if (!is_array($item) || !isset($item['html'])) {
				continue;
			}

			$document = HTMLDocument::createFromString(
				'<table>' . TypeValidator::validateString($item['html']) . '</table>',
				LIBXML_NOERROR,
				'UTF-8',
			);

			foreach ($document->querySelectorAll('tr[data-testid-row]') as $row) {
				$href = $row->querySelector('a[href^="/quote/"]')?->getAttribute('href');
				if (preg_match('~^/quote/([^/]+)/$~', $href ?? '', $tickerMatch) !== 1) {
					continue;
				}

				$fullTicker = $tickerMatch[1];
				$streamer = $row->querySelector('[data-field="regularMarketPrice"]');
				if ($streamer?->getAttribute('data-symbol') === $fullTicker) {
					$value = $streamer->getAttribute('data-value');
				} else {
					// The rest of the price cell also contains the daily change on mobile.
					$value = $row->querySelector(
						'[data-testid-cell="full_day_price"] [data-testid="change"]',
					)?->textContent;
				}

				$price = WebPriceParser::parse($value ?? '');
				if ($price === null) {
					continue;
				}

				$ticker = Strings::before($fullTicker, '-') ?? $fullTicker;
				$cryptoAsset = $this->cryptoAssetRepository->findByTicker($ticker);
				if ($cryptoAsset === null) {
					continue;
				}

				$existingRecord = $this->cryptoAssetPriceRecordRepository->findByCryptoAssetAndDate(
					$cryptoAsset,
					$today,
				);

				if ($existingRecord !== null) {
					$existingRecord->updatePrice($price, $now);
					$results[] = $existingRecord;
					$this->logger->info('Updated crypto price', [
						'ticker' => $ticker,
						'price' => $price,
					]);
					$priceRecord = $existingRecord;
				} else {
					$priceRecord = new CryptoAssetPriceRecord(
						$today,
						$cryptoAsset->getCurrency(),
						$price,
						$cryptoAsset,
						$now,
					);
					$this->entityManager->persist($priceRecord);
					$results[] = $priceRecord;
					$this->logger->info('Created crypto price record', [
						'ticker' => $ticker,
						'price' => $price,
					]);
				}

				$cryptoAsset->setCurrentPrice($priceRecord, $now);
			}
		}

		$this->systemValueFacade->updateValue(
			SystemValueEnum::CRYPTO_CURRENCY_DOWNLOADED_COUNT,
			intValue: count($results),
		);
		$this->entityManager->flush();
		$this->statisticCache->invalidateAll();

		return $results;
	}

}
