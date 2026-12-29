<?php

declare(strict_types=1);

namespace Test\Unit\Health;

use Doctrine\DBAL\Connection;
use JR\Tracker\Service\Contract\EntityManagerServiceInterface;
use JR\Tracker\Service\Contract\LoggerServiceInterface;
use JR\Tracker\Service\Implementation\HealthService;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class HealthServiceTest extends TestCase
{
  private Connection|MockObject $connection;
  private EntityManagerServiceInterface|MockObject $entityManagerService;
  private LoggerServiceInterface|MockObject $loggerService;

  protected function setUp(): void
  {
    $this->connection = $this->createMock(Connection::class);
    $this->entityManagerService = $this->createMock(EntityManagerServiceInterface::class);
    $this->loggerService = $this->createMock(LoggerServiceInterface::class);

    // getConnection() is not declared in the interface, it goes through __call
    $this->entityManagerService->method('__call')->with('getConnection')->willReturn($this->connection);
  }

  #[TestDox('HealthService: isHealthy returns true and logs nothing when the database and Redis work')]
  public function testIsHealthyWhenBothPartsWork(): void
  {
    $this->connection->expects($this->once())->method('fetchOne')->with('SELECT 1')->willReturn(1);
    $this->loggerService->expects($this->never())->method('error');

    $this->assertTrue($this->createService(fn() => true)->isHealthy());
  }

  #[TestDox('HealthService: isHealthy logs the database failure and still checks Redis')]
  public function testIsNotHealthyWhenDatabaseFails(): void
  {
    $isRedisChecked = false;
    $this->connection->method('fetchOne')->willThrowException(new \RuntimeException('Connection timed out'));
    $this->expectLoggedFailure('database', 'Connection timed out');

    $isHealthy = $this->createService(function () use (&$isRedisChecked): bool {
      $isRedisChecked = true;

      return true;
    })->isHealthy();

    $this->assertFalse($isHealthy);
    $this->assertTrue($isRedisChecked);
  }

  #[TestDox('HealthService: isHealthy logs the Redis failure')]
  public function testIsNotHealthyWhenRedisFails(): void
  {
    $this->connection->method('fetchOne')->willReturn(1);
    $this->expectLoggedFailure('redis', 'Connection refused');

    $isHealthy = $this->createService(fn() => throw new \RuntimeException('Connection refused'))->isHealthy();

    $this->assertFalse($isHealthy);
  }

  #[TestDox('HealthService: isHealthy takes a Redis ping that returns false as a failure')]
  public function testIsNotHealthyWhenRedisPingReturnsFalse(): void
  {
    $this->connection->method('fetchOne')->willReturn(1);
    $this->expectLoggedFailure('redis', 'Unexpected answer');

    $isHealthy = $this->createService(fn() => false)->isHealthy();

    $this->assertFalse($isHealthy);
  }

  private function createService(\Closure $redisPing): HealthService
  {
    return new HealthService($this->entityManagerService, $this->loggerService, $redisPing);
  }

  private function expectLoggedFailure(string $component, string $reason): void
  {
    $this->loggerService->expects($this->once())
      ->method('error')
      ->with('Health check failed', [
        'component' => $component,
        'exception' => \RuntimeException::class,
        'reason' => $reason,
      ]);
  }
}
