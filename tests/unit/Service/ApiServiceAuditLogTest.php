<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ApproveLinks\Tests\Service;

use Exception;
use OCA\ApproveLinks\AuditLog\Operation;
use OCA\ApproveLinks\Db\Link;
use OCA\ApproveLinks\Db\LinkMapper;
use OCA\ApproveLinks\Service\ApiService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use OCP\Security\ICrypto;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ApiServiceAuditLogTest extends TestCase {
	private LinkMapper&MockObject $linkMapper;
	private IURLGenerator&MockObject $urlGenerator;
	private IClient&MockObject $client;
	private ApiService $apiService;
	/** @var list<CriticalActionPerformedEvent> */
	private array $events = [];

	protected function setUp(): void {
		$this->linkMapper = $this->createMock(LinkMapper::class);
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->client = $this->createMock(IClient::class);
		$clientService = $this->createMock(IClientService::class);
		$clientService->method('newClient')->willReturn($this->client);
		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('calculateHMAC')->willReturnCallback(static fn (string $message): string => $message);
		$eventDispatcher = $this->createMock(IEventDispatcher::class);
		$eventDispatcher->method('dispatchTyped')->willReturnCallback(function (object $event): void {
			if ($event instanceof CriticalActionPerformedEvent) {
				$this->events[] = $event;
			}
		});
		$this->apiService = new ApiService(
			'approve_links',
			$this->createMock(LoggerInterface::class),
			$this->createMock(IL10N::class),
			$crypto,
			$this->urlGenerator,
			$this->linkMapper,
			$clientService,
			$eventDispatcher,
		);
	}

	private function assertEvent(Operation $operation, string $message, array $parameters): void {
		$this->assertCount(1, $this->events);
		$this->assertSame($message, $this->events[0]->getLogMessage());
		$this->assertSame($parameters, $this->events[0]->getParameters());
		if (method_exists($this->events[0], 'getOperation')) {
			$this->assertSame($operation->value, $this->events[0]->getOperation());
		}
	}

	public function testGenerateLinkLogsCreation(): void {
		$this->linkMapper->method('insert')->willReturnCallback(static function (Link $link): Link {
			$link->setId(5);
			return $link;
		});
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://cloud.example/apps/approve_links');

		$this->apiService->generateLink('https://a.example/yes', 'https://a.example/no', 'Please approve', 'admin');

		$this->assertEvent(Operation::LinkCreated, 'Approval link %s was created with approve callback %s and reject callback %s', [
			'linkId' => 5,
			'approveCallbackUri' => 'https://a.example/yes',
			'rejectCallbackUri' => 'https://a.example/no',
		]);
	}

	public function testGenerateLinkTooLongIsNotLogged(): void {
		$this->linkMapper->method('insert')->willReturnArgument(0);
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn(str_repeat('a', 100000));

		try {
			$this->apiService->generateLink('https://a.example/yes', 'https://a.example/no', 'Please approve');
			$this->fail('Expected exception');
		} catch (Exception $e) {
			$this->assertSame('link_too_long', $e->getMessage());
		}
		$this->assertSame([], $this->events);
	}

	public function testApproveLegacyLinkLogsApproval(): void {
		$this->client->method('get')->willReturn($this->createMock(IResponse::class));
		$signature = $this->apiService->getSignature('https://a.example/yes', 'https://a.example/no', 'd', null);

		$this->apiService->approve('https://a.example/yes', 'https://a.example/no', 'd', $signature);

		$this->assertEvent(Operation::LinkApproved, 'Approval link %s was approved and its approve callback %s was requested', [
			'linkId' => '',
			'callbackUri' => 'https://a.example/yes',
		]);
	}

	public function testRejectLogsRejection(): void {
		$link = new Link();
		$link->setId(9);
		$this->linkMapper->method('findById')->with(9)->willReturn($link);
		$this->client->method('get')->willReturn($this->createMock(IResponse::class));
		$signature = $this->apiService->getSignature('https://a.example/yes', 'https://a.example/no', 'd', 9);

		$this->apiService->reject('https://a.example/yes', 'https://a.example/no', 'd', $signature, 9);

		$this->assertEvent(Operation::LinkRejected, 'Approval link %s was rejected and its reject callback %s was requested', [
			'linkId' => 9,
			'callbackUri' => 'https://a.example/no',
		]);
	}

	public function testBadSignatureIsNotLogged(): void {
		try {
			$this->apiService->approve('https://a.example/yes', 'https://a.example/no', 'd', 'wrong');
			$this->fail('Expected exception');
		} catch (Exception) {
		}
		$this->assertSame([], $this->events);
	}
}
