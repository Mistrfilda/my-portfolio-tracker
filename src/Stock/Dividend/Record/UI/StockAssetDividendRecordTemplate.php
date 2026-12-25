<?php

declare(strict_types = 1);

namespace App\Stock\Dividend\Record\UI;

use App\Stock\Dividend\Record\StockAssetDividendCalendar;
use App\UI\Base\BaseAdminPresenterTemplate;
use Mistrfilda\Datetime\Types\ImmutableDateTime;

class StockAssetDividendRecordTemplate extends BaseAdminPresenterTemplate
{

	public StockAssetDividendCalendar $calendar;

	public ImmutableDateTime $now;

	public bool $hasForecast;

}
