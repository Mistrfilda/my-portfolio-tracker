<?php

declare(strict_types = 1);

namespace App\Test\Integration\Api;

use App\Admin\AppAdmin;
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
use App\Cash\Income\WorkMonthlyIncome\WorkMonthlyIncomeRepository;
use App\Currency\CurrencyEnum;
use App\Tax\Payment\TaxPaymentRoleEnum;
use App\Tax\TaxYearProfileRepository;
use App\Tax\TaxYearReport;
use App\Tax\TaxYearReportBuilder;
use App\Utils\TypeValidator;
use App\Work\Report\WorkReport;
use Doctrine\ORM\EntityManagerInterface;
use Nette\Utils\Json;
use Slim\Psr7\Factory\ServerRequestFactory;
use const DATE_ATOM;

class FinanceApiTest extends ApiTestCase
{

	public function testFinanceRequiresUserConsentAndValidParameters(): void
	{
		$portfolio = $this->getUserOAuthAccessToken($this->legacyApiAdmin, ['portfolio:read', 'market:read']);
		$client = $this->getOAuthAccessToken(['finance:read']);
		foreach (['expenses?year=2026', 'work-income?year=2026', 'work-reports', 'taxes?year=2026'] as $path) {
			$this->get($path, $portfolio, 403);
			$this->get($path, $client, 403);
		}

		$token = $this->getUserOAuthAccessToken($this->legacyApiAdmin, ['finance:read']);
		foreach (['expenses?year=2026&month=13', 'work-income', 'work-reports?page=0', 'work-reports/bad', 'taxes?year=2019'] as $path) {
			$this->get($path, $token, 400);
		}
	}

	public function testExpensesIncomeAndLastCompletedTaxesFollowTokenOwner(): void
	{
		$em = $this->getService(EntityManagerInterface::class);
		$owner = $this->legacyApiAdmin;
		$other = $this->otherOwner();
		$now = $this->createDatetime('2026-06-15');
		$account = new BankAccount($owner, 'Personal', 'KB', BankAccountTypeEnum::PERSONAL);
		$category = new ExpenseCategory('Investments', ExpenseCategoryEnum::INVESTMENT, $now);
		$main = new ExpenseTag($owner, 'Broker', $category, null, [], $now, false);
		$tag = new ExpenseTag($owner, 'Long term', null, null, [], $now, false);
		foreach ([$account, $category, $main, $tag] as $entity) {
			$em->persist($entity);
		}

		$em->persist(new WorkMonthlyIncome($owner, 2026, 1, 120.5, 1_000, $now));
		$em->persist(new WorkMonthlyIncome($owner, 2026, 6, 5.25, 800, $now));
		$em->persist(new BankIncome(
			'finance-income',
			BankSourceEnum::KOMERCNI_BANKA,
			BankTransactionType::TRANSACTION,
			5_000,
			CurrencyEnum::CZK,
			$now,
			'private',
			$now,
			$account,
		));
		foreach ([-500, -250, -100] as $index => $amount) {
			$expense = new BankExpense(
				'finance-' . $index,
				BankSourceEnum::KOMERCNI_BANKA,
				BankTransactionType::TRANSACTION,
				$amount,
				CurrencyEnum::CZK,
				$index === 2 ? $this->createDatetime('2026-07-01') : $now,
				$now,
				'private',
				$now,
				$account,
			);
			if ($index === 0) {
				$expense->setMainTag($main);
				$expense->addOtherTag($tag);
			} elseif ($index === 1) {
				$expense->updateTaxClassification(TaxPaymentRoleEnum::HEALTH_INSURANCE_ADVANCE, null, $now);
			}

			$em->persist($expense);
		}

		$em->flush();
		$report = new TaxYearReport($owner, 2026, $now, $now);
		$snapshot = $this->getService(TaxYearReportBuilder::class)->build($report);
		$report->complete($snapshot, $now);
		$em->persist($report);
		$em->persist(new TaxYearReport($owner, 2026, $now, $now->addMinutesToDatetime(5)));
		$em->flush();

		$token = $this->getUserOAuthAccessToken($owner, ['finance:read']);
		$empty = $this->getUserOAuthAccessToken($other, ['finance:read']);
		$expenses = $this->get('expenses?year=2026&month=6', $token);
		self::assertSame(-750.0, $expenses['total']);
		self::assertIsArray($expenses['trend']);
		self::assertIsArray($expenses['trend']['current']);
		self::assertIsArray($expenses['trend']['investments']);
		self::assertSame(250.0, $expenses['trend']['current'][5]);
		self::assertSame(500.0, $expenses['trend']['investments'][5]);
		self::assertSame(-500.0, $expenses['investments']);
		self::assertSame(-250.0, $expenses['excludingInvestments']);
		self::assertSame(5_000.0, $expenses['personalIncome']);
		self::assertSame(4_200.0, $expenses['workIncome']);
		self::assertIsArray($expenses['tags']);
		self::assertSame(['Long term'], array_column($expenses['tags'], 'name'));
		self::assertStringNotContainsString('private', Json::encode($expenses));
		self::assertSame([], $this->get('expenses?year=2026', $empty)['accounts']);
		self::assertSame(-850.0, $this->get('expenses?year=2026', $token)['total']);
		$income = $this->get('work-income?year=2026', $token);
		self::assertSame(125.75, $income['hours']);
		self::assertIsArray($income['plan']);
		self::assertIsArray($income['plan']['milestones']);
		self::assertContains(90_000.0, $income['plan']['milestones']);
		self::assertSame($income['items'], $this->get('work-income?year=2027', $token)['previous']);
		self::assertSame([], $this->get('work-income?year=2027', $empty)['previous']);
		self::assertSame(124_700.0, $income['total']);
		$year = $this->getDatetimeFactory()->createNow()->getYear();
		self::assertSame([], $this->get('work-income?year=' . $year, $empty)['items']);
		self::assertSame([], $this->getService(WorkMonthlyIncomeRepository::class)->findAllForAppAdmin($other, $year));

		$taxes = $this->get('taxes?year=2026', $token);
		self::assertSame('queued', $taxes['latestStatus']);
		self::assertSame($now->format(DATE_ATOM), $taxes['processedAt']);
		self::assertIsArray($taxes['snapshot']);
		self::assertSame($snapshot->totalReserveToPrepareCzk, $taxes['snapshot']['reserve']);
		self::assertIsArray($taxes['snapshot']['payments']);
		self::assertSame([250], array_column($taxes['snapshot']['payments'], 'amount'));
		self::assertNull($this->get('taxes?year=2026', $empty)['snapshot']);
		self::assertNull($this->getService(TaxYearProfileRepository::class)->findByYear(2026, $other));
	}

	public function testWorkReportPagesAndSanitizedDetailArePrivate(): void
	{
		$em = $this->getService(EntityManagerInterface::class);
		$other = $this->otherOwner();
		$now = $this->createDatetime('2026-06-15');
		foreach (range(0, 10) as $i) {
			$date = $now->addDaysToDatetime($i);
			$day = $date->format('Y-m-d');
			$report = new WorkReport($this->legacyApiAdmin, $date, [
				'schemaVersion' => 1,
				'reportDate' => $day,
				'generatedAt' => $date->format(DATE_ATOM),
				'status' => 'partial',
				'period' => ['from' => $day, 'to' => $day, 'timezone' => 'Europe/Prague'],
				'totals' => ['hours' => 2.5, 'roundedHours' => 2.5, 'entryCount' => 1, 'projectCount' => 1],
				'projects' => [[
					'id' => 1,
					'name' => 'Project',
					'client' => ['id' => 1, 'name' => 'Client'],
					'hours' => 2.5,
					'roundedHours' => 2.5,
					'entries' => [[
						'id' => 1,
						'date' => $day,
						'hours' => 2.5,
						'roundedHours' => 2.5,
						'task' => ['id' => 1, 'name' => 'Review'],
						'notes' => 'Bearer synthetic in notes',
						'isRunning' => false,
						'updatedAt' => $date->format(DATE_ATOM),
						'gitlabReferences' => [],
					]],
				]],
				'gitlabItems' => [],
				'warnings' => ['Missing context'],
				'aiSummary' => [
					'status' => 'complete',
					'model' => 'test',
					'generatedAt' => $date->format(DATE_ATOM),
					'bullets' => [['text' => 'Reviewed', 'entryIds' => [1]]],
					'error' => null,
				],
			], $date);
			$em->persist($report);
		}

		$em->flush();
		$token = $this->getUserOAuthAccessToken($this->legacyApiAdmin, ['finance:read']);
		$empty = $this->getUserOAuthAccessToken($other, ['finance:read']);
		$first = $this->get('work-reports', $token);
		self::assertTrue($first['hasMore']);
		self::assertIsArray($first['items']);
		self::assertCount(10, $first['items']);
		self::assertSame('2026-06-25', array_column($first['items'], 'date')[0]);
		self::assertFalse($this->get('work-reports?page=2', $token)['hasMore']);
		self::assertSame([], $this->get('work-reports', $empty)['items']);
		$path = 'work-reports/' . TypeValidator::validateString(array_column($first['items'], 'id')[0]);
		$this->get($path, $empty, 404);
		$detail = $this->get($path, $token);
		self::assertSame('- Reviewed', $detail['standup']);
		self::assertStringContainsString('[REDACTED]', Json::encode($detail));
		self::assertStringNotContainsString('synthetic', Json::encode($detail));
	}

	private function otherOwner(): AppAdmin
	{
		$name = 'finance-' . bin2hex(random_bytes(6));
		$other = new AppAdmin($name, $name, $name . '@example.test', 'unused', $this->createDatetime(), false, false);
		$this->getService(EntityManagerInterface::class)->persist($other);
		return $other;
	}

	/** @return array<mixed> */
	private function get(string $path, string $token, int $status = 200): array
	{
		$request = new ServerRequestFactory()->createServerRequest('GET', '/api/v1/finance/' . $path)
			->withHeader('Authorization', 'Bearer ' . $token);
		$response = $this->app->handle($request);
		self::assertSame($status, $response->getStatusCode(), (string) $response->getBody());
		self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
		$data = Json::decode((string) $response->getBody(), forceArrays: true);
		self::assertIsArray($data);
		return $data;
	}

}
