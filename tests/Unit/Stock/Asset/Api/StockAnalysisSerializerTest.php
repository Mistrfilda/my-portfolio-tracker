<?php

declare(strict_types = 1);

namespace App\Test\Unit\Stock\Asset\Api;

use App\Stock\AiAnalysis\StockAiAnalysisResultTypeEnum;
use App\Stock\AiAnalysis\StockAiAnalysisRun;
use App\Stock\AiAnalysis\StockAiAnalysisStockResult;
use App\Stock\Asset\Api\StockAnalysisSerializer;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Utils\Json;
use PHPUnit\Framework\TestCase;

class StockAnalysisSerializerTest extends TestCase
{

	public function testUsesOnlyTheMatchingCompanyAndScopeAtAnalysisTime(): void
	{
		$input = [
			'stockAssetId' => 'selected',
			'currentPrice' => 80,
			'currency' => 'EUR',
			'dividendYield' => 4.25,
			'brokers' => ['Private'],
		];
		$other = ['stockAssetId' => 'other', 'currentPrice' => 40, 'dividendYield' => 2];
		$run = $this->createStub(StockAiAnalysisRun::class);
		$run->method('getCreatedAt')->willReturn(new ImmutableDateTime());
		$run->method('getInputSnapshot')->willReturn([
			'portfolio' => [$other, $input],
			'watchlist' => [array_replace($input, ['currentPrice' => 90, 'dividendYield' => 0])],
			'simpleWatchlist' => [$other],
			'singleStock' => $input,
		]);
		$serializer = new StockAnalysisSerializer();
		foreach (StockAiAnalysisResultTypeEnum::cases() as $type) {
			$result = $this->createStub(StockAiAnalysisStockResult::class);
			$result->method('getStockAiAnalysisRun')->willReturn($run);
			$result->method('getType')->willReturn($type);
			$result->method('getStructuredData')->willReturn([
				'stockAssetId' => 'selected',
				'valuation' => ['assessment' => 'undervalued'],
				'dividend' => ['status' => 'growing'],
				'recommendation' => ['watchConditions' => ['Debt', 'Cash flow']],
				'conclusion' => 'Conclusion',
			]);
			$result->method('getV2MarginOfSafetyPercent')->willReturn(20.0);
			$data = $serializer->serialize($result);
			self::assertSame('undervalued', $data['assessment']);
			self::assertSame('growing', $data['dividendStatus']);
			self::assertSame(20.0, $data['marginOfSafetyPercent']);
			self::assertSame(["Debt\nCash flow", 'Conclusion'], array_column($data['sections'], 'text'));
			self::assertStringNotContainsString('Private', Json::encode($data));
			if ($type === StockAiAnalysisResultTypeEnum::SIMPLE_WATCHLIST) {
				self::assertNull($data['snapshotPrice']);
				self::assertNull($data['dividendYieldPercent']);
				continue;
			}

			$watchlist = $type === StockAiAnalysisResultTypeEnum::WATCHLIST;
			self::assertSame(['price' => $watchlist ? 90.0 : 80.0, 'currency' => 'EUR'], $data['snapshotPrice']);
			self::assertSame($watchlist ? 0.0 : 4.25, $data['dividendYieldPercent']);
		}
	}

}
