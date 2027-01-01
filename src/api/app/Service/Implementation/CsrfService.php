<?php

declare(strict_types=1);

namespace JR\Tracker\Service\Implementation;

use Closure;
use JR\Tracker\Enum\HttpStatusCode;
use JR\Tracker\Service\Contract\CsrfServiceInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

class CsrfService implements CsrfServiceInterface
{
  public function __construct(
    private readonly ResponseFactoryInterface $responseFactory
  ) {
  }

  public function failureHandler(): Closure
  {
    return fn(
      ServerRequestInterface $request,
      RequestHandlerInterface $handler
    ) => $this->responseFactory->createResponse()->withStatus(HttpStatusCode::FORBIDDEN->value);
  }
}
