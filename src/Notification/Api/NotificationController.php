<?php

declare(strict_types = 1);

namespace App\Notification\Api;

use App\Admin\CurrentAppAdminGetter;
use App\Notification\NotificationRepository;
use App\OAuth2\Http\OAuthResponses;
use App\Utils\TypeValidator;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Utils\Json;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Ramsey\Uuid\Uuid;
use const DATE_ATOM;

readonly class NotificationController
{

	public function __construct(
		private NotificationRepository $notifications,
		private NotificationSerializer $serializer,
		private CurrentAppAdminGetter $currentUser,
		private DatetimeFactory $datetimeFactory,
		private OAuthResponses $responses,
	)
	{
	}

	public function list(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$query = $request->getQueryParams();
		$limit = TypeValidator::validateInt($query['limit'] ?? 50);
		$cursor = TypeValidator::validateNullableString($query['cursor'] ?? null);
		$now = $this->datetimeFactory->createNow();
		$items = [];
		$hasMore = false;
		if ($cursor === null) {
			$cursor = sprintf('v1.%d.-', $now->getTimestamp());
		} else {
			if (
				preg_match('/^v1\.([1-9]\d{9})\.(-|[a-f0-9-]{36})$/D', $cursor, $parts) !== 1
				|| ($parts[2] !== '-' && !Uuid::isValid($parts[2]))
			) {
				return $this->responses->error($response, 'invalid_request', 'Invalid notification cursor.', 400);
			}

			// created_at has second precision. Wait until the second closes before ordering random UUIDs.
			$items = $this->notifications->findForDesktop(
				$this->currentUser->getAppAdmin(),
				$now->setTimestamp(TypeValidator::validateInt($parts[1])),
				$parts[2] === '-' ? null : $parts[2],
				$now,
				$limit + 1,
			);
			if (count($items) > $limit) {
				$hasMore = true;
				array_pop($items);
			}

			$last = array_last($items);
			if ($last !== null) {
				$cursor = sprintf('v1.%d.%s', $last->getCreatedAt()->getTimestamp(), $last->getId()->toString());
			}
		}

		$response->getBody()->write(Json::encode([
			'items' => array_map($this->serializer->serialize(...), $items),
			'nextCursor' => $cursor,
			'hasMore' => $hasMore,
		]));
		return $response->withHeader('Content-Type', 'application/json');
	}

	public function history(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$query = $request->getQueryParams();
		$limit = TypeValidator::validateInt($query['limit'] ?? 20);
		$cursor = TypeValidator::validateNullableString($query['cursor'] ?? null);
		$now = $this->datetimeFactory->createNow();
		$before = null;
		$beforeId = null;
		if ($cursor !== null) {
			if (
				preg_match('/^h1\.([1-9]\d{9})\.([a-f0-9-]{36})$/D', $cursor, $parts) !== 1
				|| !Uuid::isValid($parts[2])
			) {
				return $this->responses->error(
					$response,
					'invalid_request',
					'Invalid notification history cursor.',
					400,
				);
			}

			$before = $now->setTimestamp(TypeValidator::validateInt($parts[1]));
			$beforeId = $parts[2];
		}

		$items = $this->notifications->findDesktopHistory(
			$this->currentUser->getAppAdmin(),
			$now,
			$before,
			$beforeId,
			$limit + 1,
		);
		$nextCursor = null;
		if (count($items) > $limit) {
			array_pop($items);
			$last = $items[$limit - 1];
			$nextCursor = sprintf('h1.%d.%s', $last->getCreatedAt()->getTimestamp(), $last->getId()->toString());
		}

		$response->getBody()->write(Json::encode([
			'generatedAt' => $now->format(DATE_ATOM),
			'items' => array_map($this->serializer->serialize(...), $items),
			'nextCursor' => $nextCursor,
		]));
		return $response->withHeader('Content-Type', 'application/json');
	}

}
