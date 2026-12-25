<?php

declare(strict_types = 1);

namespace App\Test\Unit\Portu\Position;

use App\Asset\Price\AssetPriceEmbeddable;
use App\Currency\CurrencyEnum;
use App\Portu\Asset\PortuAsset;
use App\Portu\Asset\UI\PortuPositionChartDataProvider;
use App\Portu\Asset\UI\PortuPositionOverview;
use App\Portu\Position\PortuPosition;
use App\Portu\Position\PortuPositionFacade;
use App\Portu\Position\PortuPositionRepository;
use App\Portu\Position\UI\PortuPositionPriceFormFactory;
use App\Portu\Price\PortuAssetPriceRecord;
use App\Portu\Price\PortuAssetPriceRecordRepository;
use App\UI\Control\Form\AdminForm;
use App\UI\Control\Form\AdminFormFactory;
use App\Utils\TypeValidator;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

class PortuPositionOverviewTest extends TestCase
{

	public function testChartIsChronologicalWhileRecentRecordsAreNewestFirst(): void
	{
		$position = self::createStub(PortuPosition::class);
		$position->method('getCurrency')->willReturn(CurrencyEnum::EUR);
		$records = [];
		foreach ([6, 2, 1, 4, 5, 3] as $day) {
			$records[$day] = $this->record($position, $day);
		}

		$position->method('getPriceRecords')->willReturn($records);
		$overview = new PortuPositionOverview($position);
		self::assertSame([$records[6], $records[5], $records[4], $records[3], $records[2]], $overview->recent);
		$chart = (new PortuPositionChartDataProvider($overview))->getChartData()->jsonSerialize();
		$datasets = TypeValidator::validateArray($chart['datasets']);
		self::assertSame(' EUR', $chart['tooltipSuffix']);
		self::assertSame('1. 1. 2026', TypeValidator::validateArray($chart['labels'])[0]);
		self::assertSame(
			[101.0, 102.0, 103.0, 104.0, 105.0, 106.0],
			TypeValidator::validateArray($datasets[0])['data'],
		);
		self::assertSame([51.0, 52.0, 53.0, 54.0, 55.0, 56.0], TypeValidator::validateArray($datasets[1])['data']);
	}

	#[TestWith([false, false])]
	#[TestWith([true, false])]
	#[TestWith([true, true])]
	public function testQuickEntryDefaultsAndOverwriteProtection(bool $existing, bool $confirmed): void
	{
		$today = new ImmutableDateTime('2026-01-07');
		$clock = self::createStub(DatetimeFactory::class);
		$clock->method('createToday')->willReturn($today);
		$position = self::createStub(PortuPosition::class);
		$position->method('getId')->willReturn(Uuid::uuid4());
		$position->method('getAsset')->willReturn(self::createStub(PortuAsset::class));
		$latest = $this->record($position, 6);
		$records = self::createStub(PortuAssetPriceRecordRepository::class);
		$records->method('findByPositionAndDate')->willReturn($existing ? $latest : null);
		$forms = self::createStub(AdminFormFactory::class);
		$form = $this->getMockBuilder(AdminForm::class)->onlyMethods(['isSubmitted'])->getMock();
		$form->expects($this->atLeastOnce())->method('isSubmitted')->willReturn(false);
		$forms->method('create')->willReturn($form);
		$canSave = !$existing || $confirmed;
		$facade = $this->createMock(PortuPositionFacade::class);
		$facade->expects($canSave ? $this->once() : $this->never())->method('updatePriceForDate')
			->with($position->getId(), $existing ? $latest->getDate() : $today, 111.5, 56.0, !$existing)
			->willReturn($latest);
		$factory = new PortuPositionPriceFormFactory(
			$forms,
			$facade,
			$records,
			$clock,
			self::createStub(PortuPositionRepository::class),
		);
		$saved = false;
		$form = $factory->createQuick($position, $latest, static function () use (&$saved): void {
			$saved = true;
		});
		$defaults = $form->getValues();
		self::assertEquals($today, $defaults->date);
		self::assertSame(106.0, $defaults->currentValuePrice);
		self::assertTrue($defaults->shouldUpdateWholePosition);

		$form->setValues([
			'date' => $existing ? $latest->getDate() : $today,
			'currentValuePrice' => '111,5',
			'overwrite' => $confirmed,
			'shouldUpdateWholePosition' => !$existing,
		]);
		$form->validate();
		if (!$form->hasErrors()) {
			$form->onSuccess[0]($form, $form->getValues());
		}

		self::assertSame($canSave, $saved, implode(' ', $form->getErrors()));
		if (!$canSave) {
			self::assertStringContainsString('přepsání', implode(' ', $form->getErrors()));
		}
	}

	private function record(PortuPosition $position, int $day): PortuAssetPriceRecord
	{
		$date = new ImmutableDateTime('2026-01-0' . $day);
		return new PortuAssetPriceRecord(
			$date,
			CurrencyEnum::EUR,
			new AssetPriceEmbeddable(100 + $day, CurrencyEnum::EUR),
			new AssetPriceEmbeddable(50 + $day, CurrencyEnum::EUR),
			$position,
			$date,
		);
	}

}
