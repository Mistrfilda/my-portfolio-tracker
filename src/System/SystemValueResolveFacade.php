<?php

declare(strict_types = 1);

namespace App\System;

use App\System\Resolver\SystemValueResolver;
use App\UI\Control\Datagrid\Datagrid;
use App\UI\Filter\DatetimeFormatFilter;
use App\Utils\TypeValidator;
use InvalidArgumentException;
use Mistrfilda\Datetime\Types\ImmutableDateTime;

class SystemValueResolveFacade
{

	//phpcs:disable
	/**
	 * @param SystemValueResolver[] $resolvers
	 */
	public function __construct(private array $resolvers)
	{
	}
	//phpcs:enable

	/**
	 * @return array<string, string>
	 */
	public function getAllValues(): array
	{
		$values = [];
		foreach (SystemValueEnum::cases() as $case) {
			foreach ($this->resolvers as $resolver) {
				if ($case->getResolverClass() === $resolver::class) {
					$values[$case->getLabel()] = $this->formatValue($resolver->getValueForEnum($case));
				}
			}
		}

		return $values;
	}

	public function getValue(SystemValueEnum $enum): string
	{
		return $this->formatValue($this->resolve($enum));
	}

	public function getOverview(): SystemOverview
	{
		return new SystemOverview(
			priceTotal: TypeValidator::validateInt($this->resolve(SystemValueEnum::ENABLED_STOCK_ASSETS)),
			priceCount: TypeValidator::validateInt($this->resolve(SystemValueEnum::LAST_UPDATED_STOCK_PRICES_COUNT)),
			dividendTotal: TypeValidator::validateInt($this->resolve(SystemValueEnum::DIVIDENDS_STOCK_ASSETS_WEB)),
			dividendCount: $this->count(SystemValueEnum::DIVIDENDS_UPDATED_COUNT),
			valuationTotal: TypeValidator::validateInt($this->resolve(SystemValueEnum::STOCK_VALUATION_COUNT)),
			valuationCount: $this->count(SystemValueEnum::STOCK_VALUATION_DOWNLOADED_COUNT),
			analystTargetCount: $this->count(SystemValueEnum::STOCK_VALUATION_ANALYST_INSIGHT_DOWNLOADED_COUNT),
			twelveDataUpdatedAt: $this->timestamp(SystemValueEnum::TWELVE_DATA_UPDATED_AT),
			pseUpdatedAt: $this->timestamp(SystemValueEnum::PSE_DATA_UPDATED_AT),
			puppeteerUpdatedAt: $this->timestamp(SystemValueEnum::PUPPETER_UPDATED_AT),
			dividendsUpdatedAt: $this->timestamp(SystemValueEnum::DIVIDENDS_UPDATED_AT),
			valuationsUpdatedAt: $this->timestamp(SystemValueEnum::STOCK_VALUATION_DOWNLOADED_AT),
			cnbCurrencyCount: $this->count(SystemValueEnum::CNB_CURRENCY_DOWNLOADED_COUNT),
			ecbCurrencyCount: $this->count(SystemValueEnum::ECB_CURRENCY_DOWNLOADED_COUNT),
			cryptoPriceCount: $this->count(SystemValueEnum::CRYPTO_CURRENCY_DOWNLOADED_COUNT),
			industryCount: $this->count(SystemValueEnum::STOCK_VALUATION_UPDATED_STOCK_ASSET_INDUSTRIES_COUNT),
			monitoringEnabledAt: $this->timestamp(SystemValueEnum::STOCK_DATA_MONITORING_ENABLED_AT),
			expenseTagsProcessedAt: $this->timestamp(SystemValueEnum::EXPENSE_TAGS_PROCESSED_AT),
			phpDeployVersion: TypeValidator::validateString(
				$this->resolve(SystemValueEnum::CURRENT_PHP_DEPLOY_VERSION),
			),
			nginxDeployVersion: TypeValidator::validateString(
				$this->resolve(SystemValueEnum::CURRENT_NGINX_DEPLOY_VERSION),
			),
		);
	}

	/**
	 * @return array<string, string>
	 */
	public function getAllValuesByEnumType(): array
	{
		$values = [];
		foreach (SystemValueEnum::cases() as $case) {
			foreach ($this->resolvers as $resolver) {
				if ($case->getResolverClass() === $resolver::class) {
					$values[$case->value] = $this->formatValue($resolver->getValueForEnum($case));
				}
			}
		}

		return $values;
	}

	private function resolve(SystemValueEnum $enum): string|int|ImmutableDateTime|null
	{
		foreach ($this->resolvers as $resolver) {
			if ($enum->getResolverClass() === $resolver::class) {
				return $resolver->getValueForEnum($enum);
			}
		}

		throw new InvalidArgumentException();
	}

	private function count(SystemValueEnum $enum): int|null
	{
		return TypeValidator::validateNullableInt($this->resolve($enum));
	}

	private function timestamp(SystemValueEnum $enum): ImmutableDateTime|null
	{
		return TypeValidator::validateNullableImmutableDatetime($this->resolve($enum));
	}

	private function formatValue(string|int|ImmutableDateTime|null $value): string
	{
		if ($value === null) {
			return Datagrid::NULLABLE_PLACEHOLDER;
		}

		if ($value instanceof ImmutableDateTime) {
			return DatetimeFormatFilter::formatValue($value);
		}

		return (string) $value;
	}

}
