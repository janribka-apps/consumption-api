<?php

declare(strict_types=1);

namespace JR\Tracker\Service\Contract;

interface CsrfServiceInterface
{
  public function failureHandler(): \Closure;
}
