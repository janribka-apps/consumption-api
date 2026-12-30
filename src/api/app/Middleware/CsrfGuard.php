<?php

declare(strict_types=1);

namespace JR\Tracker\Middleware;

use Slim\Csrf\Guard;

// The library looks for the token in headers with an underscore (csrf_name, csrf_value). Those never arrive: nginx
// drops them and PHP-FPM would pass them on with a hyphen.
class CsrfGuard extends Guard
{
  public function getTokenNameKey(): string
  {
    return 'X-CSRF-Name';
  }

  public function getTokenValueKey(): string
  {
    return 'X-CSRF-Value';
  }
}
