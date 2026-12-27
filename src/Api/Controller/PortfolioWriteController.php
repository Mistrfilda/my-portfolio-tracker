<?php

declare(strict_types = 1);

namespace App\Api\Controller;

use App\Asset\Price\AssetPriceEmbeddable;
use App\Currency\CurrencyEnum;
use App\Doctrine\LockModeEnum;
use App\Doctrine\NoEntityFoundException;
use App\OAuth2\Http\OAuthResponses;
use App\Portu\Position\PortuPositionFacade;
use App\Portu\Position\PortuPositionRepository;
use App\Portu\Price\PortuAssetPriceRecordRepository;
use App\Stock\Asset\Api\StockAssetSerializer;
use App\Stock\Asset\StockAssetRepository;
use App\Stock\Broker\StockBrokerAccountRepository;
use App\Stock\Position\Closed\StockClosedPositionFacade;
use App\Stock\Position\StockPositionFacade;
use App\Stock\Position\StockPositionRepository;
use App\Utils\TypeValidator;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Utils\Json;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use const DATE_ATOM;

final readonly class PortfolioWriteController
{

	public function __construct(
		private StockAssetRepository $assets,
		private StockBrokerAccountRepository $accounts,
		private StockPositionRepository $positions,
		private StockPositionFacade $purchases,
		private StockClosedPositionFacade $sales,
		private PortuPositionRepository $portuPositions,
		private PortuAssetPriceRecordRepository $prices,
		private PortuPositionFacade $portu,
		private EntityManagerInterface $em,
		private DatetimeFactory $clock,
		private OAuthResponses $responses,
	)
	{
	}

	public function options(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$stocks = [];
		foreach ($this->assets->findAll() as $asset) {
			$stocks[] = [
				'stock' => StockAssetSerializer::reference($asset),
				'currency' => $asset->getCurrency()->value,
				'exchange' => $asset->getExchange()->format(),
			];
		}

		$accounts = [];
		foreach ($this->accounts->findActiveForAppAdmin() as $account) {
			$accounts[] = [
				'id' => $account->getId()->toString(),
				'label' => $account->getDisplayLabel(),
				'currency' => $account->getDefaultCurrency()?->value,
				'isDefault' => $account->isDefault(),
			];
		}

		return $this->json($response, [
			'generatedAt' => $this->clock->createNow()->format(DATE_ATOM),
			'stocks' => $stocks,
			'accounts' => $accounts,
		]);
	}

	public function portu(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$body = TypeValidator::validateArray($request->getParsedBody());
		return $this->save($response, $body, function (ImmutableDateTime $date) use ($body): UuidInterface|null {
			$id = $this->id($body['positionId']);
			$position = $this->portuPositions->getById($id, LockModeEnum::PESSIMISTIC_WRITE);
			if ($date->format('Y-m-d') < $position->getStartDate()->format('Y-m-d')) {
				throw new InvalidArgumentException('Value predates the position.');
			}

			$existing = $this->prices->findByPositionAndDate($date, $position);
			$previous = isset($body['previous']) ? TypeValidator::validateArray($body['previous']) : null;
			if (
				$position->getCurrency()->value !== $body['currency']
				|| ($existing === null) !== ($previous === null)
				|| ($existing !== null && $previous !== null && (
					$existing->getCurrency() !== $position->getCurrency()
					|| $existing->getCurrentValue()->getPrice() !== TypeValidator::validateFloat(
						$previous['currentValue'],
					)
					|| $existing->getTotalInvestedAmount()->getPrice() !== TypeValidator::validateFloat(
						$previous['investedAmount'],
					)
				))
			) {
				return null;
			}

			$this->portu->updatePriceForDate(
				$id,
				$date,
				TypeValidator::validateFloat($body['currentValue']),
				TypeValidator::validateFloat($body['investedAmount']),
				TypeValidator::validateBool($body['updatePosition']),
			);
			return $id;
		});
	}

	public function purchase(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$body = TypeValidator::validateArray($request->getParsedBody());
		return $this->save($response, $body, function (ImmutableDateTime $date) use ($body): UuidInterface|null {
			$stock = $this->assets->getById($this->id($body['stockId']));
			if ($stock->getCurrency()->value !== $body['currency']) {
				return null;
			}

			$accountId = isset($body['accountId']) ? $this->id($body['accountId']) : null;
			if ($accountId !== null && !$this->accounts->getById($accountId)->isActive()) {
				throw new NoEntityFoundException();
			}

			$pieces = TypeValidator::validateInt($body['pieces']);
			$price = TypeValidator::validateFloat($body['pricePerPiece']);
			return $this->purchases->create(
				$stock->getId(),
				$pieces,
				$price,
				$date,
				$this->brokerTotal($body, $pieces * $price, $stock->getCurrency()),
				isset($body['brokerTotal']),
				$accountId,
			)->getId();
		});
	}

	public function sale(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$body = TypeValidator::validateArray($request->getParsedBody());
		return $this->save($response, $body, function (ImmutableDateTime $date) use ($body): UuidInterface|null {
			$id = $this->id($body['positionId']);
			$position = $this->positions->getById($id, LockModeEnum::PESSIMISTIC_WRITE);
			if (
				$position->isPositionClosed()
				|| !$position->getAsset()->getId()->equals($this->id($body['stockId']))
				|| $position->getOrderPiecesCount() !== TypeValidator::validateInt($body['pieces'])
				|| $position->getCurrency()->value !== $body['currency']
			) {
				return null;
			}

			$price = TypeValidator::validateFloat($body['pricePerPiece']);
			$total = $this->brokerTotal($body, $price * $position->getOrderPiecesCount(), $position->getCurrency());
			if (
				$date->format('Y-m-d') < $position->getOrderDate()->format('Y-m-d')
				|| $total->getCurrency() !== $position->getTotalInvestedAmountInBrokerCurrency()->getCurrency()
			) {
				throw new InvalidArgumentException('Invalid sale date or broker currency.');
			}

			$this->sales->create($id, $price, $date, $total, isset($body['brokerTotal']));
			return $id;
		});
	}

	/** @param array<mixed> $body */
	private function brokerTotal(array $body, float $total, CurrencyEnum $currency): AssetPriceEmbeddable
	{
		if (!isset($body['brokerTotal'])) {
			return new AssetPriceEmbeddable($total, $currency);
		}

		$broker = TypeValidator::validateArray($body['brokerTotal']);
		return new AssetPriceEmbeddable(
			TypeValidator::validateFloat($broker['amount']),
			CurrencyEnum::from(TypeValidator::validateString($broker['currency'])),
		);
	}

	private function id(mixed $value): UuidInterface
	{
		$id = TypeValidator::validateString($value);
		if (!Uuid::isValid($id)) {
			throw new InvalidArgumentException('Invalid identifier.');
		}

		return Uuid::fromString($id);
	}

	/**
	 * @param array<mixed> $body
	 * @param callable(ImmutableDateTime): (UuidInterface|null) $action
	 */
	private function save(ResponseInterface $response, array $body, callable $action): ResponseInterface
	{
		try {
			$date = TypeValidator::validateString($body['date']);
			if (
				preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts) !== 1
				|| !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
			) {
				throw new InvalidArgumentException('Invalid calendar date.');
			}

			$id = $this->em->getConnection()->transactional(static fn () => $action(new ImmutableDateTime($date)));
		} catch (NoEntityFoundException) {
			return $this->responses->error($response, 'not_found', 'Portfolio item not found.', 404);
		} catch (InvalidArgumentException) {
			return $this->responses->error($response, 'invalid_request', 'Invalid portfolio entry.', 400);
		}

		if ($id === null) {
			return $this->responses->error($response, 'conflict', 'Refresh the position before saving.', 409);
		}

		return $this->json($response, ['positionId' => $id->toString()]);
	}

	/** @param array<string, mixed> $data */
	private function json(ResponseInterface $response, array $data): ResponseInterface
	{
		$response->getBody()->write(Json::encode($data));
		return $this->responses->noStore($response->withHeader('Content-Type', 'application/json'));
	}

}
