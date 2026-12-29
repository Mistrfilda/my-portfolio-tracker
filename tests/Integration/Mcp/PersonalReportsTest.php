<?php

declare(strict_types = 1);

namespace App\Test\Integration\Mcp;

use App\Admin\AppAdmin;
use App\Asset\Price\AssetPriceEmbeddable;
use App\Cash\Bank\Account\BankAccount;
use App\Cash\Bank\Account\BankAccountTypeEnum;
use App\Cash\Bank\BankSourceEnum;
use App\Cash\Bank\BankTransactionType;
use App\Cash\Expense\Bank\BankExpense;
use App\Cash\Expense\Category\ExpenseCategory;
use App\Cash\Expense\Category\ExpenseCategoryEnum;
use App\Cash\Expense\Tag\ExpenseTag;
use App\Cash\Income\Bank\BankIncome;
use App\Cash\Income\WorkMonthlyIncome\WorkMonthlyIncome;
use App\Currency\CurrencyEnum;
use App\Dashboard\DashboardValueGroupEnum;
use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalTypeEnum;
use App\Portu\Asset\PortuAsset;
use App\Portu\Position\PortuPosition;
use App\Statistic\PortfolioStatistic;
use App\Statistic\PortfolioStatisticControlTypeEnum;
use App\Statistic\PortfolioStatisticRecord;
use App\Statistic\PortolioStatisticType;
use App\Test\Integration\Api\ApiTestCase;
use App\Utils\TypeValidator;
use Doctrine\ORM\EntityManagerInterface;
use Nette\Utils\Json;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

class PersonalReportsTest extends ApiTestCase
{

	public function testInvalidFiltersAreReportedAsToolErrors(): void
	{
		$token = $this->getUserOAuthAccessToken($this->legacyApiAdmin, ['mcp:read']);
		foreach ([
			['get_expenses', ['month' => 13]],
			['get_expenses', ['tagId' => 1]],
			['get_expenses', ['section' => 'transactions', 'offset' => -1]],
			['get_income', ['accountType' => 'unknown']],
			['get_income', ['section' => 'all']],
			['get_income', ['offset' => 1]],
			['get_work_income', ['year' => 2019]],
			['get_portfolio_goals', ['status' => 'deleted']],
			['get_portfolio_goals', ['goalId' => 'invalid']],
			['get_portfolio_performance', ['month' => 1]],
		] as [$name, $arguments]) {
			$this->call($token, $name, $arguments, expectError: true);
		}
	}

	public function testBankTransactionsUseSettlementDatesAndNeverReturnRawTextOrOtherOwnersTags(): void
	{
		$em = $this->getService(EntityManagerInterface::class);
		$owner = $this->legacyApiAdmin;
		$other = $this->otherOwner();
		$now = $this->createDatetime('2026-06-15');
		$personal = new BankAccount($owner, 'Personal', 'KB', BankAccountTypeEnum::PERSONAL);
		$business = new BankAccount($owner, 'Business', 'KB', BankAccountTypeEnum::BUSINESS);
		$category = new ExpenseCategory('Investments', ExpenseCategoryEnum::INVESTMENT, $now);
		$main = new ExpenseTag($owner, 'Broker', $category, null, [], $now, false);
		$tag = new ExpenseTag($owner, 'Long term', null, null, [], $now, false);
		$foreign = new ExpenseTag($other, 'Not for this user', null, null, [], $now, false);
		foreach ([$personal, $business, $category, $main, $tag, $foreign] as $entity) {
			$em->persist($entity);
		}

		for ($i = 1; $i <= 21; $i++) {
			$em->persist(new BankIncome(
				'private-income-' . $i,
				BankSourceEnum::KOMERCNI_BANKA,
				BankTransactionType::TRANSACTION,
				$i,
				CurrencyEnum::CZK,
				$now,
				'private bank text',
				$now,
				$i === 21 ? $business : $personal,
			));
		}

		foreach ([-500, -250, -100] as $index => $amount) {
			$expense = new BankExpense(
				'private-expense-' . $index,
				BankSourceEnum::KOMERCNI_BANKA,
				BankTransactionType::TRANSACTION,
				$amount,
				CurrencyEnum::CZK,
				$index === 2 ? $this->createDatetime('2025-06-10') : $now,
				$this->createDatetime('2026-05-31'),
				'private bank text',
				$now,
				$personal,
			);
			if ($index === 0) {
				$expense->setMainTag($main);
				$expense->addOtherTag($tag);
				$expense->addOtherTag($foreign);
			}

			$em->persist($expense);
		}

		$em->flush();
		$token = $this->getUserOAuthAccessToken($owner, ['mcp:read']);
		$empty = $this->getUserOAuthAccessToken($other, ['mcp:read']);
		$period = ['year' => 2026, 'month' => 6];
		$expenses = $this->call($token, 'get_expenses', $period);
		self::assertEquals(-750, $expenses['total']);
		self::assertEquals(-500, $expenses['investments']);
		self::assertEquals(-250, $expenses['excludingInvestments']);
		self::assertSame('2026-06-15', $expenses['lastSettlementDate']);
		$comparison = self::section($expenses, 'monthlyComparison', 0);
		self::assertEquals(-100, $comparison['previousYearTotal']);
		self::assertEquals(-250, $comparison['excludingInvestments']);
		self::assertArrayNotHasKey('items', self::section($expenses, 'categories', 0));
		self::assertSame(['Long term'], array_column(self::section($expenses, 'tags'), 'name'));
		self::assertArrayNotHasKey('personalIncome', $expenses);
		self::assertSame([], $this->call($empty, 'get_expenses', $period)['monthlyComparison']);

		$details = $period + ['section' => 'transactions'];
		$page = $this->call($token, 'get_expenses', $details + ['tagId' => $tag->getId(), 'category' => 'Investment']);
		self::assertSame(1, $page['totalCount']);
		$transaction = self::section($page, 'items', 0);
		self::assertSame('Broker', $transaction['mainTag']);
		self::assertSame([$tag->getId()], $transaction['tagIds']);
		self::assertSame('2026-05-31', $transaction['transaction']);
		self::assertStringNotContainsString('private', Json::encode($page));

		$summary = $this->call($token, 'get_income', $period);
		self::assertEquals(231, $summary['total']);
		self::assertSame('2026-06-15', $summary['lastSettlementDate']);
		self::assertEquals(['personal' => 210, 'business' => 21], $summary['byAccountType']);
		self::assertSame(21, self::section($summary, 'months', 0)['count']);
		self::assertSame(0, $this->call($empty, 'get_income', $period)['totalCount']);
		$first = $this->call($token, 'get_income', $details);
		self::assertSame(20, $first['nextOffset']);
		$last = $this->call($token, 'get_income', $details + ['offset' => $first['nextOffset']]);
		self::assertNull($last['nextOffset']);
		$rows = [...self::section($first, 'items'), ...self::section($last, 'items')];
		self::assertEqualsCanonicalizing(range(1, 21), array_column($rows, 'amount'));
		self::assertStringNotContainsString('private', Json::encode($rows));
		self::assertSame(1, $this->call($token, 'get_income', $details + ['accountType' => 'business'])['totalCount']);
	}

	public function testWorkIncomeAndGoalsFollowTheUserIncludingHistoryById(): void
	{
		$em = $this->getService(EntityManagerInterface::class);
		$other = $this->otherOwner();
		$now = $this->createDatetime();
		$owner = $this->legacyApiAdmin;
		$em->persist(new WorkMonthlyIncome($owner, $now->getYear(), $now->getMonth(), 5.25, 800, $now));
		$start = $now->modify('first day of this month');
		$end = $now->modify('last day of this month');
		$goal = new PortfolioGoal($owner, $start, $end, PortfolioGoalTypeEnum::MONTHLY_INCOME, 8400, null, $now);
		$goal->start(0, 4200, $now);
		$em->persist($goal);
		$em->flush();
		$token = $this->getUserOAuthAccessToken($owner, ['mcp:read']);
		$empty = $this->getUserOAuthAccessToken($other, ['mcp:read']);
		$work = $this->call($token, 'get_work_income');
		self::assertEquals(4200, $work['total']);
		self::assertSame(5.25, $work['hours']);
		$progress = self::section($work, 'currentMonthProgress');
		self::assertEquals(50, $progress['completionPercent']);
		self::assertSame(5.25, $progress['hoursNeeded']);
		self::assertNull($this->call($empty, 'get_work_income')['currentMonthProgress']);

		$goals = $this->call($token, 'get_portfolio_goals', ['status' => 'active']);
		self::assertSame(1, self::section($goals, 'results')['active']);
		$item = self::section($goals, 'items', 0);
		self::assertSame('currency', self::section($item, 'goal')['unit']);
		self::assertArrayNotHasKey('history', $item);
		$id = ['goalId' => $goal->getId()->toString()];
		$this->call($empty, 'get_portfolio_goals', $id, expectError: true);
		self::assertSame([], $this->call($empty, 'get_portfolio_goals')['items']);
		$detail = $this->call($token, 'get_portfolio_goals', $id);
		$point = self::section($detail, 'history', 'items', 0);
		self::assertEquals(4200, $point['value']);
		self::assertArrayHasKey('plannedValue', $point);
	}

	public function testAllAssetsAndHistoricalPerformanceStayWithTheirOwner(): void
	{
		$em = $this->getService(EntityManagerInterface::class);
		$other = $this->otherOwner();
		$owner = $this->legacyApiAdmin;
		$now = $this->createDatetime();
		$asset = new PortuAsset($owner, 'Portu', CurrencyEnum::CZK, $now);
		$em->persist($asset);
		$em->persist(new PortuPosition(
			$asset,
			$owner,
			$now,
			new AssetPriceEmbeddable(100, CurrencyEnum::CZK),
			new AssetPriceEmbeddable(0, CurrencyEnum::CZK),
			new AssetPriceEmbeddable(125, CurrencyEnum::CZK),
			new AssetPriceEmbeddable(100, CurrencyEnum::CZK),
			$now,
		));
		foreach (['2025-01-03' => 100, '2025-01-30' => 125] as $day => $value) {
			$date = $this->createDatetime($day);
			$record = new PortfolioStatisticRecord($owner, $date);
			$em->persist($record);
			foreach ([
				PortolioStatisticType::TOTAL_INVESTED_IN_CZK->value => 100,
				PortolioStatisticType::TOTAL_VALUE_IN_CZK->value => $value,
			] as $type => $balance) {
				$em->persist(new PortfolioStatistic(
					$record,
					$date,
					DashboardValueGroupEnum::TOTAL_VALUES,
					$type,
					(string) $balance,
					'blue',
					null,
					null,
					PortolioStatisticType::from($type),
					PortfolioStatisticControlTypeEnum::SIMPLE_VALUE,
					null,
				));
			}
		}

		$em->flush();
		$token = $this->getUserOAuthAccessToken($owner, ['mcp:read']);
		$empty = $this->getUserOAuthAccessToken($other, ['mcp:read']);
		$assets = $this->call($token, 'get_assets_overview');
		self::assertEquals(125, self::section($assets, 'total')['currentValue']);
		self::assertEquals(100, self::section($assets, 'portu')['weightPercent']);
		self::assertEquals(0, self::section($assets, 'stocks')['weightPercent']);
		self::assertEquals(0, self::section($this->call($empty, 'get_assets_overview'), 'portu')['weightPercent']);
		$annual = $this->call($token, 'get_portfolio_performance');
		self::assertSame([null], array_column(self::section($annual, 'items'), 'month'));
		self::assertSame([], $this->call($empty, 'get_portfolio_performance')['items']);
		$year = $this->call($token, 'get_portfolio_performance', ['year' => 2025]);
		self::assertSame([null, 1], array_column(self::section($year, 'items'), 'month'));
		$month = $this->call($token, 'get_portfolio_performance', ['year' => 2025, 'month' => 1]);
		self::assertSame([self::section($year, 'items', 1)], $month['items']);
		self::assertSame('2025-01-03', self::section($month, 'items', 0)['from']);
		$summary = self::section($month, 'items', 0, 'summary');
		self::assertEquals(25, $summary['timeWeightedReturnPercent']);
		self::assertEquals(25, $summary['totalProfit']);
		$missing = $this->call($token, 'get_portfolio_performance', ['year' => 2025, 'month' => 2]);
		self::assertSame([], $missing['items']);
	}

	/** @return array<mixed> */
	private static function section(mixed $value, string|int ...$path): array
	{
		self::assertIsArray($value);
		foreach ($path as $key) {
			self::assertArrayHasKey($key, $value);
			$value = $value[$key];
			self::assertIsArray($value);
		}

		return $value;
	}

	private function otherOwner(): AppAdmin
	{
		$name = 'mcp-' . bin2hex(random_bytes(6));
		$other = new AppAdmin($name, $name, $name . '@example.test', 'unused', $this->createDatetime(), false, false);
		$this->getService(EntityManagerInterface::class)->persist($other);
		return $other;
	}

	/**
	 * @param array<string, int|string> $arguments
	 * @return array<mixed>
	 */
	private function call(string $token, string $name, array $arguments = [], bool $expectError = false): array
	{
		$request = new ServerRequestFactory()->createServerRequest('POST', 'http://localhost/api/mcp')
			->withHeader('Authorization', 'Bearer ' . $token)
			->withHeader('Content-Type', 'application/json')
			->withHeader('Accept', 'application/json, text/event-stream')
			->withBody(new StreamFactory()->createStream(Json::encode([
				'jsonrpc' => '2.0',
				'id' => 1,
				'method' => 'tools/call',
				'params' => ['name' => $name, 'arguments' => (object) $arguments],
			])));
		$response = $this->app->handle($request);
		self::assertSame(200, $response->getStatusCode());
		self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
		$body = TypeValidator::validateArray(Json::decode((string) $response->getBody(), forceArrays: true));
		$result = TypeValidator::validateArray($body['result']);
		self::assertSame($expectError, $result['isError'] ?? false, $name);
		return $expectError ? [] : TypeValidator::validateArray($result['structuredContent']);
	}

}
