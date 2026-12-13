<?php

declare(strict_types = 1);

namespace App\Test\Unit\Stock\AiAnalysis\Codex;

use App\Admin\AppAdmin;
use App\Stock\AiAnalysis\Codex\StockAiAnalysisCodexBundleFactory;
use App\Stock\AiAnalysis\StockAiAnalysisRun;
use App\Stock\AiAnalysis\V2\StockAiAnalysisV2PromptGenerator;
use App\Stock\AiAnalysis\V2\StockAiAnalysisV2SchemaFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use ZipArchive;

class StockAiAnalysisCodexBundleFactoryTest extends TestCase
{

	public function testCreatesSelfContainedBundleWithSeparateCompanyInputs(): void
	{
		$tempDir = sys_get_temp_dir() . '/stock_ai_analysis_codex_' . bin2hex(random_bytes(8));
		FileSystem::createDir($tempDir);
		$runId = Uuid::uuid4();
		$snapshot = $this->createSnapshot($runId->toString());
		$snapshot['investorInstructions'] = 'Keep core holdings.';
		$snapshot['investorProfile'] = [
			'taxResidence' => 'CZ',
			'baseCurrency' => 'CZK',
			'considerCapitalGainsTaxTest' => true,
			'capitalGainsTaxTestWeightPercent' => 15,
			'brokers' => [['name' => 'Broker A', 'provider' => 'other', 'accountType' => 'standard']],
		];
		$snapshot['portfolioContext'] = ['positions' => [[
			'stockAssetId' => $snapshot['portfolio'][0]['stockAssetId'],
			'performance1Day' => null,
			'performance7Days' => -3.5,
			'profitLossPercent' => 12.5,
		]]];
		$run = new StockAiAnalysisRun(
			$this->createStub(AppAdmin::class),
			'Prompt',
			true,
			true,
			false,
			null,
			new ImmutableDateTime('2026-07-21 10:00:00'),
			stockTicker: 'SINGLE',
			stockName: 'Single Corp',
			analysisSchemaVersion: 2,
			inputSnapshot: $snapshot,
			id: $runId,
		);
		$schemaFactory = new StockAiAnalysisV2SchemaFactory();
		$factory = new StockAiAnalysisCodexBundleFactory(
			new StockAiAnalysisV2PromptGenerator($schemaFactory),
			$schemaFactory,
			$tempDir,
		);

		try {
			$bundle = $factory->create($run);
			self::assertSame(4, $run->getCodexCompanyTaskCount());
			self::assertFileExists($bundle->filePath);
			self::assertSame(sprintf('stock-ai-analysis-%s.zip', $runId->toString()), $bundle->downloadName);

			$zip = new ZipArchive();
			self::assertTrue($zip->open($bundle->filePath));
			self::assertNotFalse($zip->locateName('AGENTS.md'));
			self::assertNotFalse($zip->locateName('instructions/system.md'));
			self::assertNotFalse($zip->locateName('instructions/task.md'));
			self::assertNotFalse($zip->locateName('schema/company-result.schema.json'));
			self::assertNotFalse($zip->locateName('schema/result.schema.json'));
			foreach (['schema/result.schema.json', 'schema/company-result.schema.json'] as $path) {
				$schema = Json::decode((string) $zip->getFromName($path), forceArrays: true);
				self::assertContains(
					'consider_buying',
					$schema['properties']['simpleWatchlistAnalysis']['items']['properties']['recommendation']['properties']['action']['enum'],
				);
			}

			self::assertNotFalse($zip->locateName('validate-stock-json.mjs'));
			self::assertNotSame('', trim((string) $zip->getFromName('validate-stock-json.mjs')));
			self::assertNotFalse($zip->locateName('input/context.json'));
			$context = Json::decode((string) $zip->getFromName('input/context.json'), forceArrays: true);
			self::assertSame($snapshot['portfolioContext'], $context['portfolioContext']);
			self::assertSame($snapshot['investorProfile'], $context['investorProfile']);
			self::assertNotFalse(
				$zip->locateName('input/portfolio-001-' . $snapshot['portfolio'][0]['stockAssetId'] . '.json'),
			);
			self::assertNotFalse(
				$zip->locateName('input/watchlist-001-' . $snapshot['watchlist'][0]['stockAssetId'] . '.json'),
			);
			self::assertNotFalse(
				$zip->locateName(
					'input/simple-watchlist-001-' . $snapshot['simpleWatchlist'][0]['stockAssetId'] . '.json',
				),
			);
			self::assertFalse($zip->locateName('result.json'));
			foreach (['portfolio', 'watchlist', 'singleStock'] as $scope) {
				$company = $scope === 'singleStock' ? $snapshot[$scope] : $snapshot[$scope][0];
				$path = $scope === 'singleStock'
					? 'input/stock.json'
					: sprintf('input/%s-001-%s.json', $scope, $company['stockAssetId']);
				$input = Json::decode((string) $zip->getFromName($path), forceArrays: true);
				self::assertEquals($company, $input);
				self::assertSame('not_applicable', $input['internalValuation']['models'][0]['availability']);
				self::assertSame('Industry rule', $input['internalValuation']['models'][0]['availabilityReason']);
				self::assertSame(
					'2026-07-20T12:00:00+02:00',
					$input['fundamentalMetadata']['dilutedEps']['importedAt'],
				);
			}

			self::assertStringContainsString(
				'already evaluated model applicability',
				(string) $zip->getFromName('instructions/system.md'),
			);
			self::assertStringContainsString(
				'Live web research is mandatory',
				(string) $zip->getFromName('AGENTS.md'),
			);
			self::assertStringContainsString(
				'Web research complements the supplied fundamentals and internal valuations',
				(string) $zip->getFromName('AGENTS.md'),
			);
			self::assertStringContainsString(
				'prefer verified primary disclosures over imported aggregates',
				(string) $zip->getFromName('instructions/system.md'),
			);
			self::assertStringContainsString(
				'you may build a separate independent estimate',
				(string) $zip->getFromName('instructions/system.md'),
			);
			self::assertStringContainsString(
				StockAiAnalysisCodexBundleFactory::START_PROMPT,
				(string) $zip->getFromName('README.md'),
			);
			self::assertStringContainsString(
				StockAiAnalysisCodexBundleFactory::START_PROMPT,
				(string) $zip->getFromName('AGENTS.md'),
			);
			self::assertStringContainsString(
				'node validate-stock-json.mjs schema/result.schema.json result.json',
				(string) $zip->getFromName('AGENTS.md'),
			);
			self::assertStringContainsString(
				'node validate-stock-json.mjs schema/company-result.schema.json <partial-file>',
				(string) $zip->getFromName('instructions/task.md'),
			);
			self::assertStringContainsString(
				'comprehensive investment assessment as of analysisAsOf',
				(string) $zip->getFromName('instructions/system.md'),
			);
			self::assertStringContainsString(
				'3–5 fiscal years',
				(string) $zip->getFromName('instructions/system.md'),
			);
			self::assertStringContainsString(
				'currentPrice: null means a local quote is missing',
				(string) $zip->getFromName('instructions/system.md'),
			);
			self::assertStringContainsString(
				'State the researched price, currency, and quote date in valuation.summary',
				(string) $zip->getFromName('instructions/system.md'),
			);
			self::assertStringContainsString(
				'follow the canonical purchase, quote-research, and currency rules',
				(string) $zip->getFromName('instructions/task.md'),
			);
			self::assertStringContainsString(
				'Keep core holdings.',
				(string) $zip->getFromName('instructions/system.md'),
			);
			self::assertStringNotContainsString(
				'Keep core holdings.',
				(string) $zip->getFromName('instructions/task.md'),
			);
			self::assertStringNotContainsString(
				'Keep core holdings.',
				(string) $zip->getFromName('input/context.json'),
			);
			self::assertSame('Keep core holdings.', $run->getInputSnapshot()['investorInstructions']);

			self::assertTrue($zip->close());
		} finally {
			FileSystem::delete($tempDir);
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	private function createSnapshot(string $runId): array
	{
		$companyData = [
			'dilutedEps' => 5.0,
			'fundamentalMetadata' => ['dilutedEps' => ['importedAt' => '2026-07-20T12:00:00+02:00']],
			'internalValuation' => [
				'industry' => ['mappingName' => 'Banks - Regional'],
				'models' => [[
					'model' => 'FreeCashFlowValuationModel',
					'availability' => 'not_applicable',
					'availabilityReason' => 'Industry rule',
					'fairValue' => null,
				]],
			],
		];
		return [
			'schemaVersion' => 2,
			'runId' => $runId,
			'analysisAsOf' => '2026-07-21T10:00:00+02:00',
			'timezone' => 'Europe/Prague',
			'scope' => [
				'includesPortfolio' => true,
				'includesWatchlist' => true,
				'includesSimpleWatchlist' => true,
				'includesMarketOverview' => false,
				'includesStockAnalysis' => true,
				'portfolioPromptType' => null,
			],
			'conventions' => ['narrativeLanguage' => 'cs'],
			'portfolio' => [[
				...$companyData,
				'stockAssetId' => Uuid::uuid4()->toString(),
				'stockAssetName' => 'Portfolio Corp',
				'stockAssetTicker' => 'PORT',
				'currency' => 'USD',
			]],
			'watchlist' => [[
				...$companyData,
				'stockAssetId' => Uuid::uuid4()->toString(),
				'stockAssetName' => 'Watch Corp',
				'stockAssetTicker' => 'WATCH',
				'currency' => 'EUR',
			]],
			'simpleWatchlist' => [[
				'stockAssetId' => Uuid::uuid4()->toString(),
				'stockAssetName' => 'SIMPLE',
				'stockAssetTicker' => 'SIMPLE',
				'currency' => 'USD',
				'currentPrice' => null,
				'recommendedEntryPrice' => 50.0,
			]],
			'portfolioContext' => [],
			'singleStock' => [
				...$companyData,
				'stockAssetId' => Uuid::uuid4()->toString(),
				'stockAssetName' => 'Single Corp',
				'stockAssetTicker' => 'SINGLE',
				'currency' => 'USD',
			],
		];
	}

}
