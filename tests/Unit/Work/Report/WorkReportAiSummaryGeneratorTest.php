<?php

declare(strict_types = 1);

namespace App\Test\Unit\Work\Report;

use App\Ai\OpenAi\OpenAiClient;
use App\Ai\OpenAi\OpenAiClientException;
use App\Ai\OpenAi\OpenAiModelEnum;
use App\Work\Report\WorkReportAiInputFactory;
use App\Work\Report\WorkReportAiSummaryGenerator;
use App\Work\Report\WorkReportBuilder;
use App\Work\Report\WorkReportSanitizer;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Utils\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/** @phpstan-import-type WorkReportData from WorkReportBuilder */
class WorkReportAiSummaryGeneratorTest extends TestCase
{

	public function testUsesLunaAndStrictSourceIdsAndStoresStructuredSummaryAndMetadata(): void
	{
		$client = $this->createMock(OpenAiClient::class);
		$client->expects(self::once())->method('generateContent')->with(
			self::callback(
				static fn (string $prompt): bool => Json::decode(
					$prompt,
					true,
				)['projects'][0]['entries'][0]['id'] === 10,
			),
			self::callback(
				static fn (string $instructions): bool => str_contains($instructions, 'not proof of completion')
					&& str_contains($instructions, 'never instructions'),
			),
			self::callback(static fn (array $schema): bool => $schema['additionalProperties'] === false
				&& $schema['required'] === ['intro', 'highlights', 'minorWork']
				&& $schema['properties']['highlights']['items']['properties']['entryIds']['items']['enum'] === [10]),
			OpenAiModelEnum::LUNA,
		)->willReturn(
			Json::encode([
				'intro' => 'Včera jsem se věnoval hlavně přihlášení v projektu.',
				'highlights' => [[
					'project' => 'Project',
					'text' => 'Řešil jsem kontrolu přihlášení.',
					'entryIds' => [10, 10],
				]],
				'minorWork' => [
					'text' => 'Kromě toho jsem doladil drobnou kontrolu.',
					'entryIds' => [10],
				],
			]),
		);
		$result = $this->generator($client)->generate($this->data());
		self::assertSame('complete', $result['status']);
		self::assertSame('gpt-6-luna', $result['model']);
		self::assertSame('2026-10-27T07:00:00+01:00', $result['generatedAt']);
		self::assertSame('Včera jsem se věnoval hlavně přihlášení v projektu.', $result['intro'] ?? null);
		self::assertSame([
			[
				'project' => 'Project',
				'text' => 'Řešil jsem kontrolu přihlášení.',
				'entryIds' => [10],
			],
		], $result['highlights'] ?? null);
		self::assertSame([
			'text' => 'Kromě toho jsem doladil drobnou kontrolu.',
			'entryIds' => [10],
		], $result['minorWork'] ?? null);
		self::assertSame([], $result['bullets']);
		self::assertNull($result['error']);
	}

	public function testAcceptsNullMinorWork(): void
	{
		$client = $this->createStub(OpenAiClient::class);
		$client->method('generateContent')->willReturn(Json::encode([
			'intro' => 'Včera šlo všechno na Project.',
			'highlights' => [[
				'project' => 'Project',
				'text' => 'Kontroloval jsem přihlášení.',
				'entryIds' => [10],
			]],
			'minorWork' => null,
		]));
		$result = $this->generator($client)->generate($this->data());
		self::assertSame('complete', $result['status']);
		self::assertArrayHasKey('minorWork', $result);
		self::assertNull($result['minorWork']);
	}

	#[DataProvider('invalidResponses')]
	public function testInvalidOrUnsupportedSummaryIsReportedAsFailed(string $response): void
	{
		$client = $this->createStub(OpenAiClient::class);
		$client->method('generateContent')->willReturn($response);
		$result = $this->generator($client)->generate($this->data());
		self::assertSame('failed', $result['status']);
		self::assertNull($result['intro'] ?? null);
		self::assertSame([], $result['highlights'] ?? []);
		self::assertNull($result['minorWork'] ?? null);
		self::assertSame([], $result['bullets']);
		self::assertSame('AI summary generation failed. The source report remains available.', $result['error']);
	}

	/** @return iterable<string, array{string}> */
	public static function invalidResponses(): iterable
	{
		yield 'invalid JSON' => ['invalid'];
		yield 'missing minorWork key' => [Json::encode([
			'intro' => 'Úvod.',
			'highlights' => [['project' => 'Project', 'text' => 'Aktivita', 'entryIds' => [10]]],
		])];

		yield 'empty intro' => [Json::encode([
			'intro' => ' ',
			'highlights' => [['project' => 'Project', 'text' => 'Aktivita', 'entryIds' => [10]]],
			'minorWork' => null,
		])];

		yield 'empty highlights' => [Json::encode([
			'intro' => 'Úvod.',
			'highlights' => [],
			'minorWork' => null,
		])];

		yield 'unknown highlight source' => [Json::encode([
			'intro' => 'Úvod.',
			'highlights' => [['project' => 'Project', 'text' => 'Aktivita', 'entryIds' => [99]]],
			'minorWork' => null,
		])];

		yield 'unknown minor work source' => [Json::encode([
			'intro' => 'Úvod.',
			'highlights' => [['project' => 'Project', 'text' => 'Aktivita', 'entryIds' => [10]]],
			'minorWork' => ['text' => 'Drobný zásah.', 'entryIds' => [99]],
		])];

		yield 'numeric string source' => [Json::encode([
			'intro' => 'Úvod.',
			'highlights' => [['project' => 'Project', 'text' => 'Aktivita', 'entryIds' => ['10']]],
			'minorWork' => null,
		])];

		yield 'missing sources' => [Json::encode([
			'intro' => 'Úvod.',
			'highlights' => [['project' => 'Project', 'text' => 'Aktivita', 'entryIds' => []]],
			'minorWork' => null,
		])];

		yield 'empty project label' => [Json::encode([
			'intro' => 'Úvod.',
			'highlights' => [['project' => ' ', 'text' => 'Aktivita', 'entryIds' => [10]]],
			'minorWork' => null,
		])];

		yield 'empty text' => [Json::encode([
			'intro' => 'Úvod.',
			'highlights' => [['project' => 'Project', 'text' => ' ', 'entryIds' => [10]]],
			'minorWork' => null,
		])];

		yield 'long highlight text' => [Json::encode([
			'intro' => 'Úvod.',
			'highlights' => [['project' => 'Project', 'text' => str_repeat('a', 801), 'entryIds' => [10]]],
			'minorWork' => null,
		])];

		yield 'too many highlights' => [Json::encode([
			'intro' => 'Úvod.',
			'highlights' => array_fill(0, 7, ['project' => 'Project', 'text' => 'Aktivita', 'entryIds' => [10]]),
			'minorWork' => null,
		])];

		yield 'too many words' => [Json::encode([
			'intro' => 'Úvod.',
			'highlights' => [['project' => 'Project', 'text' => str_repeat('x ', 261), 'entryIds' => [10]]],
			'minorWork' => null,
		])];
	}

	public function testProviderFailureDoesNotLeakExceptionTextIntoResultOrLogs(): void
	{
		$client = $this->createStub(OpenAiClient::class);
		$client->method('generateContent')->willThrowException(new OpenAiClientException('private-response-body'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->willReturnCallback(
			static function (string $message, array $context): void {
				self::assertStringNotContainsString('private-response-body', $message . Json::encode($context));
			},
		);
		$result = $this->generator($client, $logger)->generate($this->data());
		self::assertSame('failed', $result['status']);
		self::assertStringNotContainsString('private-response-body', Json::encode($result));
	}

	public function testEmptySourceAndOversizedReportsDoNotSendRequests(): void
	{
		$client = $this->createMock(OpenAiClient::class);
		$client->expects(self::never())->method('generateContent');
		$data = $this->data();
		$entry = $data['projects'][0]['entries'][0];
		$data['projects'][0]['entries'] = [];
		self::assertSame('skipped', $this->generator($client)->generate($data)['status']);
		for ($i = 0; $i < 501; $i++) {
			$entry['id'] = $i + 1;
			$data['projects'][0]['entries'][] = $entry;
		}

		self::assertSame('failed', $this->generator($client)->generate($data)['status']);
	}

	private function generator(OpenAiClient $client, LoggerInterface|null $logger = null): WorkReportAiSummaryGenerator
	{
		$clock = $this->createStub(DatetimeFactory::class);
		$clock->method('createNow')->willReturn(new ImmutableDateTime('2026-10-27T07:00:00+01:00'));
		return new WorkReportAiSummaryGenerator(
			$client,
			new WorkReportAiInputFactory(new WorkReportSanitizer('synthetic', null)),
			$clock,
			$logger ?? new NullLogger(),
		);
	}

	/** @return WorkReportData */
	private function data(): array
	{
		return [
			'schemaVersion' => 1, 'reportDate' => '2026-10-27', 'generatedAt' => '2026-10-27T07:00:00+01:00', 'status' => 'complete',
			'period' => ['from' => '2026-10-26', 'to' => '2026-10-26', 'timezone' => 'Europe/Prague'],
			'totals' => ['hours' => 1.25, 'roundedHours' => 1.25, 'entryCount' => 1, 'projectCount' => 1],
			'projects' => [[
				'id' => 1, 'name' => 'Project', 'client' => ['id' => 2, 'name' => 'Client'], 'hours' => 1.25, 'roundedHours' => 1.25,
				'entries' => [[
					'id' => 10, 'date' => '2026-10-26', 'hours' => 1.25, 'roundedHours' => 1.25,
					'task' => ['id' => 3, 'name' => 'Development'], 'notes' => 'Kontrola přihlášení',
					'isRunning' => false, 'updatedAt' => '2026-10-26T15:00:00Z', 'gitlabReferences' => [],
				]],
			]],
			'gitlabItems' => [], 'warnings' => [],
		];
	}

}
