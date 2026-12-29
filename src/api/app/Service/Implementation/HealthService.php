<?php

declare(strict_types=1);

namespace JR\Tracker\Service\Implementation;

use JR\Tracker\Service\Contract\EntityManagerServiceInterface;
use JR\Tracker\Service\Contract\HealthServiceInterface;
use JR\Tracker\Service\Contract\LoggerServiceInterface;

class HealthService implements HealthServiceInterface
{
  // The ping is a closure, because an injected Redis would connect (and fail) while this service is being built
  public function __construct(
    private readonly EntityManagerServiceInterface $entityManagerService,
    private readonly LoggerServiceInterface $loggerService,
    private readonly \Closure $redisPing,
  ) {
  }

  public function isHealthy(): bool
  {
    // Both checks always run, so the log shows every broken part
    $isDatabaseHealthy = $this->check(
      'database',
      fn() => $this->entityManagerService->getConnection()->fetchOne('SELECT 1')
    );
    $isRedisHealthy = $this->check('redis', $this->redisPing);

    return $isDatabaseHealthy && $isRedisHealthy;
  }

  #region Private methods
  private function check(string $component, \Closure $probe): bool
  {
    try {
      // Redis answers some errors (e.g. too many clients) with false instead of an exception
      if (!$probe()) {
        throw new \RuntimeException('Unexpected answer');
      }

      return true;
    } catch (\Throwable $e) {
      $this->loggerService->error('Health check failed', [
        'component' => $component,
        'exception' => $e::class,
        'reason' => $e->getMessage(),
      ]);

      return false;
    }
  }
  #endregion
}
