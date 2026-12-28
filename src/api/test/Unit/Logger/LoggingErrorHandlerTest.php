<?php

declare(strict_types=1);

namespace Test\Unit\Logger;

use JR\Tracker\Enum\HttpStatusCode;
use JR\Tracker\Service\Contract\LoggerServiceInterface;
use JR\Tracker\Shared\ErrorHandler\LoggingErrorHandler;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Slim\CallableResolver;
use Slim\Exception\HttpNotFoundException;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

class LoggingErrorHandlerTest extends TestCase
{
  private LoggerServiceInterface|MockObject $loggerService;
  private ServerRequestInterface $request;
  private LoggingErrorHandler $errorHandler;

  protected function setUp(): void
  {
    $this->loggerService = $this->createMock(LoggerServiceInterface::class);
    $this->request = (new ServerRequestFactory())
      ->createServerRequest('GET', 'https://api.example.com/api/user?token=secret');

    $this->errorHandler = new LoggingErrorHandler(
      new CallableResolver(),
      new ResponseFactory(),
      $this->loggerService
    );
  }

  #[TestDox('LoggingErrorHandler: an uncaught exception is logged as error with its trace and previous exceptions')]
  public function testLogsUncaughtExceptionAsError(): void
  {
    $previous = new \InvalidArgumentException('Root cause');
    $exception = new \RuntimeException('Boom', 0, $previous);

    $this->loggerService->expects($this->once())
      ->method('error')
      ->with('Boom', [
        'exception' => \RuntimeException::class,
        'code' => 0,
        'method' => 'GET',
        'path' => '/api/user',
        'file' => __FILE__,
        'line' => $exception->getLine(),
        'trace' => $exception->getTraceAsString(),
        'previous' => [[
          'exception' => \InvalidArgumentException::class,
          'message' => 'Root cause',
          'file' => __FILE__,
          'line' => $previous->getLine(),
        ]],
      ]);
    $this->loggerService->expects($this->never())->method('info');

    $response = ($this->errorHandler)($this->request, $exception, false, true, true);

    $this->assertSame(HttpStatusCode::INTERNAL_SERVER_ERROR->value, $response->getStatusCode());
  }

  #[TestDox('LoggingErrorHandler: a 404 is logged as info without a trace')]
  public function testLogsNotFoundAsInfo(): void
  {
    $this->loggerService->expects($this->once())
      ->method('info')
      ->with('Not found.', [
        'exception' => HttpNotFoundException::class,
        'code' => HttpStatusCode::NOT_FOUND->value,
        'method' => 'GET',
        'path' => '/api/user',
      ]);
    $this->loggerService->expects($this->never())->method('error');

    $response = ($this->errorHandler)($this->request, new HttpNotFoundException($this->request), false, true, true);

    $this->assertSame(HttpStatusCode::NOT_FOUND->value, $response->getStatusCode());
  }
}
