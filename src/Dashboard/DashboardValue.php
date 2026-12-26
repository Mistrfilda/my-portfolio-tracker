<?php

declare(strict_types = 1);

namespace App\Dashboard;

use App\Statistic\PortolioStatisticType;
use App\UI\Icon\SvgIcon;
use JsonSerializable;

class DashboardValue implements JsonSerializable
{

	public function __construct(
		private readonly string $label,
		private readonly string $value,
		private readonly string $color,
		private readonly SvgIcon|null $svgIcon = null,
		private readonly string|null $description = null,
		private readonly PortolioStatisticType|null $type = null,
		private readonly string|null $helpText = null,
		public readonly float|null $amount = null,
	)
	{
	}

	public function getPortfolioShare(self $portfolio): float|null
	{
		if ($this->amount === null || $portfolio->amount === null || $portfolio->amount <= 0) {
			return null;
		}

		return $this->amount / $portfolio->amount * 100;
	}

	public function getLabel(): string
	{
		return $this->label;
	}

	public function getValue(): string
	{
		return $this->value;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function jsonSerialize(): array
	{
		return [
			'label' => $this->label,
			'value' => $this->value,
			'color' => $this->color,
			'svgIcon' => $this->getSvgIcon(),
			'description' => $this->description,
			'type' => $this->type?->value,
		];
	}

	public function getColor(): string
	{
		return $this->color;
	}

	public function getSvgIconEnum(): SvgIcon|null
	{
		return $this->svgIcon;
	}

	public function getSvgIcon(): string|null
	{
		return $this->svgIcon?->value;
	}

	public function getDescription(): string|null
	{
		return $this->description;
	}

	public function getType(): PortolioStatisticType|null
	{
		return $this->type;
	}

	public function getHelpText(): string|null
	{
		return $this->helpText;
	}

}
