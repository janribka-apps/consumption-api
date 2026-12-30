<?php

declare(strict_types=1);

namespace Test\Unit\Auth;

use JR\Tracker\Enum\HttpStatusCode;
use JR\Tracker\Middleware\CsrfGuard;
use JR\Tracker\Middleware\ExposeCsrfTokenMiddleware;
use JR\Tracker\Service\Implementation\CsrfService;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

class CsrfGuardTest extends TestCase
{
  private RequestHandlerInterface|MockObject $handler;
  private CsrfGuard $guard;

  /** @var array<string, string> */
  private array $storage = [];

  protected function setUp(): void
  {
    $responseFactory = new ResponseFactory();

    $this->handler = $this->createMock(RequestHandlerInterface::class);
    $this->guard = new CsrfGuard(
      $responseFactory,
      storage: $this->storage,
      failureHandler: (new CsrfService($responseFactory))->failureHandler(),
      persistentTokenMode: true
    );
    $this->guard->generateToken();
  }

  #[TestDox('CsrfGuard: process accepts the token from X-CSRF-Name and X-CSRF-Value')]
  public function testProcessAcceptsTokenFromHeaders(): void
  {
    $this->handler->expects($this->once())
      ->method('handle')
      ->willReturn((new ResponseFactory())->createResponse());

    $request = $this->makePostRequest()
      ->withHeader('X-CSRF-Name', $this->guard->getTokenName())
      ->withHeader('X-CSRF-Value', $this->guard->getTokenValue());

    $this->assertSame(HttpStatusCode::OK->value, $this->guard->process($request, $this->handler)->getStatusCode());
  }

  #[TestDox('CsrfGuard: process answers 403 without a token and does not call the handler')]
  public function testProcessRejectsMissingToken(): void
  {
    $this->handler->expects($this->never())->method('handle');

    $response = $this->guard->process($this->makePostRequest(), $this->handler);

    $this->assertSame(HttpStatusCode::FORBIDDEN->value, $response->getStatusCode());
  }

  #[TestDox('CsrfGuard: process answers 403 to a wrong token and does not call the handler')]
  public function testProcessRejectsWrongToken(): void
  {
    $this->handler->expects($this->never())->method('handle');

    $request = $this->makePostRequest()
      ->withHeader('X-CSRF-Name', $this->guard->getTokenName())
      ->withHeader('X-CSRF-Value', 'wrong-token');

    $response = $this->guard->process($request, $this->handler);

    $this->assertSame(HttpStatusCode::FORBIDDEN->value, $response->getStatusCode());
  }

  #[TestDox('ExposeCsrfTokenMiddleware: process sends the token in the headers that CsrfGuard reads')]
  public function testExposeCsrfTokenSendsTokenInSameHeaders(): void
  {
    $container = $this->createMock(ContainerInterface::class);
    $container->method('get')->with('csrf')->willReturn($this->guard);
    $this->handler->method('handle')->willReturn((new ResponseFactory())->createResponse());

    $response = (new ExposeCsrfTokenMiddleware($container))->process($this->makePostRequest(), $this->handler);

    $this->assertSame($this->guard->getTokenName(), $response->getHeaderLine('X-CSRF-Name'));
    $this->assertNotSame('', $response->getHeaderLine('X-CSRF-Value'));
  }

  private function makePostRequest(): ServerRequestInterface
  {
    return (new ServerRequestFactory())->createServerRequest('POST', '/api/web/auth/login');
  }
}
