<?php

declare(strict_types=1);

namespace JR\Tracker\Service\Contract;

interface HealthServiceInterface
{
  public function isHealthy(): bool;
}
