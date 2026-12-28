<?php

declare(strict_types=1);

namespace JR\Tracker\Shared\ErrorHandler;

use JR\Tracker\Enum\HttpStatusCode;
use JR\Tracker\Service\Contract\LoggerServiceInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Slim\Exception\HttpException;
use Slim\Handlers\ErrorHandler;
use Slim\Interfaces\CallableResolverInterface;

class LoggingErrorHandler extends ErrorHandler
{
  public function __construct(
    CallableResolverInterface $callableResolver,
    ResponseFactoryInterface $responseFactory,
    private readonly LoggerServiceInterface $loggerService,
  ) {
    parent::__construct($callableResolver, $responseFactory);
  }

  protected function writeToErrorLog(): void
  {
    $exception = $this->exception;
    $context = [
      'exception' => $exception::class,
      'code' => $exception->getCode(),
      'method' => $this->request->getMethod(),
      // Without the query string, which may carry personal data or tokens
      'path' => $this->request->getUri()->getPath(),
    ];

    // Decided by the exception, because Slim sets $statusCode to 200 for every OPTIONS request
    if ($exception instanceof HttpException && $exception->getCode() < HttpStatusCode::INTERNAL_SERVER_ERROR->value) {
      $this->loggerService->info($exception->getMessage(), $context);

      return;
    }

    $this->loggerService->error($exception->getMessage(), $context + [
      'file' => $exception->getFile(),
      'line' => $exception->getLine(),
      'trace' => $exception->getTraceAsString(),
      'previous' => $this->getPreviousExceptions($exception),
    ]);
  }

  #region Private methods
  private function getPreviousExceptions(\Throwable $exception): array
  {
    $previousExceptions = [];

    while ($exception = $exception->getPrevious()) {
      $previousExceptions[] = [
        'exception' => $exception::class,
        'message' => $exception->getMessage(),
        'file' => $exception->getFile(),
        'line' => $exception->getLine(),
      ];
    }

    return $previousExceptions;
  }
  #endregion
}
