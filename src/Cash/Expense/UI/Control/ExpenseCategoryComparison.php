<?php

declare(strict_types = 1);

namespace App\Cash\Expense\UI\Control;

use App\Cash\Expense\Category\ExpenseCategory;
use App\Cash\Expense\Category\ExpenseCategoryEnum;
use App\UI\Icon\SvgIcon;

final readonly class ExpenseCategoryComparison
{

	public float $change;

	public float|null $relativeChange;

	public float|null $share;

	public SvgIcon $icon;

	public function __construct(
		public ExpenseCategory|null $category,
		public float $amount,
		float $previous,
		float $total,
		public bool $hasPayments,
	)
	{
		$this->change = $amount - $previous;
		$this->relativeChange = $previous === 0.0 ? null : $this->change / abs($previous) * 100;
		$this->share = $total === 0.0 ? null : $amount / $total * 100;
		$this->icon = match ($category?->getEnumName()) {
			ExpenseCategoryEnum::INVESTMENT => SvgIcon::ARROW_TRENDING_UP,
			ExpenseCategoryEnum::HOME_UTILITIES => SvgIcon::HOME,
			ExpenseCategoryEnum::HYPERMARKETS, ExpenseCategoryEnum::ESHOP_OTHER => SvgIcon::BUILDING_STOREFRONT,
			ExpenseCategoryEnum::TRAVEL => SvgIcon::BRIEFCASE,
			ExpenseCategoryEnum::RESTAURANT => SvgIcon::USERS,
			ExpenseCategoryEnum::LEISURE, ExpenseCategoryEnum::CHARITY => SvgIcon::GIFT,
			ExpenseCategoryEnum::ONLINE_SUBSCRIPTION, ExpenseCategoryEnum::WORK_SOFTWARE => SvgIcon::COLLECTION,
			ExpenseCategoryEnum::CASH_OPERATION, ExpenseCategoryEnum::TAX => SvgIcon::BANKNOTES,
			null => SvgIcon::TAG,
			default => SvgIcon::CREDIT_CARD,
		};
	}

}
