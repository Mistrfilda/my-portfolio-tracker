<?php

declare(strict_types = 1);

namespace App\Test\Unit\Mcp\Tool;

use App\Admin\AppAdmin;
use App\Admin\CurrentAppAdminGetter;
use App\Asset\Api\PortfolioAmountsSerializer;
use App\Asset\Price\AssetPrice;
use App\Asset\Price\AssetPriceEmbeddable;
use App\Asset\Price\SummaryPriceService;
use App\Crypto\Asset\CryptoAsset;
use App\Crypto\Position\CryptoPosition;
use App\Crypto\Position\CryptoPositionRepository;
use App\Crypto\Price\CryptoAssetPriceRecord;
use App\Currency\CurrencyConversionFacade;
use App\Currency\CurrencyEnum;
use App\Mcp\Support\McpInvalidInputException;
use App\Mcp\Tool\AssetsOverviewTool;
use App\Portu\Position\PortuPositionRepository;
use App\Stock\Asset\StockAsset;
use App\Stock\Position\StockPosition;
use App\Stock\Position\StockPositionRepository;
use App\UI\Icon\SvgIcon;
use Doctrine\ORM\NoResultException;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use PHPUnit\Framework\TestCase;
use const DATE_ATOM;

class AssetsOverviewToolTest extends TestCase
{

	public function testWeightsUseConvertedValuesAndInvestedAmountsUseBrokerCosts(): void
	{
		$result = $this->tool()->execute();
		self::assertIsArray($result['total']);
		self::assertSame(800.0, $result['total']['currentValue']);
		self::assertSame(680.0, $result['total']['investedAmount']);
		self::assertSame(120.0, $result['total']['profit']);
		self::assertIsArray($result['stocks']);
		self::assertSame(75.0, $result['stocks']['weightPercent']);
		self::assertIsArray($result['crypto']);
		self::assertSame(25.0, $result['crypto']['weightPercent']);
		self::assertSame(new ImmutableDateTime('2026-03-01')->format(DATE_ATOM), $result['crypto']['oldestValueAt']);
	}

	public function testMissingQuoteDoesNotMakeOtherWeightsLookLarger(): void
	{
		$this->expectException(McpInvalidInputException::class);
		$this->expectExceptionMessageIs('Missing valid price for TST.');
		$this->tool(quoted: false)->execute();
	}

	public function testDoesNotSubstituteZeroForMissingRate(): void
	{
		$this->expectException(McpInvalidInputException::class);
		$this->expectExceptionMessageIs('Required exchange rate data is unavailable.');
		$this->tool(hasRate: false)->execute();
	}

	private function tool(bool $quoted = true, bool $hasRate = true): AssetsOverviewTool
	{
		$now = new ImmutableDateTime('2026-03-01');
		$clock = self::createStub(DatetimeFactory::class);
		$clock->method('createNow')->willReturn($now);
		$owner = self::createStub(AppAdmin::class);
		$user = self::createStub(CurrentAppAdminGetter::class);
		$user->method('getAppAdmin')->willReturn($owner);
		$stock = self::createStub(StockAsset::class);
		$stock->method('getCurrency')->willReturn(CurrencyEnum::CZK);
		$stock->method('getAssetCurrentPrice')->willReturn(new AssetPrice($stock, 300, CurrencyEnum::CZK));
		$position = self::createStub(StockPosition::class);
		$position->method('getAsset')->willReturn($stock);
		$position->method('getCurrentTotalAmount')->willReturn(new AssetPrice($stock, 600, CurrencyEnum::CZK));
		$position->method('getTotalInvestedAmountInBrokerCurrency')->willReturn(
			new AssetPrice($stock, 500, CurrencyEnum::CZK),
		);
		$stocks = self::createStub(StockPositionRepository::class);
		$stocks->method('findAllOpenedForAppAdmin')->willReturn([$position]);
		$asset = new CryptoAsset('Test', 'TST', SvgIcon::CRYPTO_BITCOIN, $now);
		if ($quoted) {
			$asset->setCurrentPrice(new CryptoAssetPriceRecord($now, CurrencyEnum::USD, 80, $asset, $now), $now);
		}

		$crypto = self::createStub(CryptoPositionRepository::class);
		$crypto->method('findAllOpenedForAppAdmin')->willReturn([
			new CryptoPosition(
				$owner,
				$asset,
				0.125,
				70,
				$now,
				new AssetPriceEmbeddable(180, CurrencyEnum::CZK),
				true,
				$now,
			),
		]);
		$conversion = self::createStub(CurrencyConversionFacade::class);
		if ($hasRate) {
			$conversion->method('getConvertedAssetPrice')->willReturnCallback(
				static fn (AssetPrice $price): AssetPrice => new AssetPrice(
					$asset,
					$price->getPrice() * 20,
					CurrencyEnum::CZK,
				),
			);
		} else {
			$conversion->method('getConvertedAssetPrice')->willThrowException(new NoResultException());
		}

		$prices = new SummaryPriceService($conversion);
		return new AssetsOverviewTool(
			$user,
			$stocks,
			$crypto,
			self::createStub(PortuPositionRepository::class),
			$prices,
			new PortfolioAmountsSerializer($prices),
			$clock,
		);
	}

}
