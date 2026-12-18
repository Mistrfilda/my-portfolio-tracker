<?php

declare(strict_types = 1);

namespace App\Asset\Price\Downloader;

use App\Utils\TypeValidator;

final class WebPriceParser
{

	public static function parse(string $value): float|null
	{
		// Validate the entire quote before removing thousands separators.
		if (preg_match('/\A(?:[$€£]\s*)?((?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d+)?)\z/u', trim($value), $matches) !== 1) {
			return null;
		}

		$price = TypeValidator::validateFloat(str_replace(',', '', $matches[1]));
		return is_finite($price) && $price > 0 ? $price : null;
	}

}
