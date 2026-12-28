<?php

declare(strict_types=1);

namespace Test\Unit\Auth;

use JR\Tracker\Config;
use JR\Tracker\DataObject\Config\AuthCookieConfig;
use JR\Tracker\Enum\HttpStatusCode;
use JR\Tracker\Enum\SameSiteEnum;
use JR\Tracker\Middleware\AuthMiddleware;
use JR\Tracker\Middleware\RateLimitMiddleware;
use JR\Tracker\Service\Contract\CookieServiceInterface;
use JR\Tracker\Service\Contract\LoggerServiceInterface;
use JR\Tracker\Service\Contract\RequestServiceInterface;
use JR\Tracker\Shared\ResponseFormatter\ResponseFormatter;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Interfaces\RouteInterface;
use Slim\Interfaces\RouteParserInterface;
use Slim\Routing\RouteContext;
use Slim\Routing\RoutingResults;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

class AuthMiddlewaresTest extends TestCase
{
  private const string COOKIE_NAME = 'web_refresh_token';
  private const string ROUTE_NAME = 'login';
  private const string CLIENT_IP = '203.0.113.10';

  private CookieServiceInterface|MockObject $cookieService;
  private ResponseFactoryInterface|MockObject $responseFactory;
  private RequestServiceInterface|MockObject $requestService;
  private Config|MockObject $config;
  private ResponseFormatter|MockObject $responseFormatter;
  private LoggerServiceInterface|MockObject $loggerService;
  private RequestHandlerInterface|MockObject $handler;
  private RateLimiterFactory $rateLimiterFactory;
  private AuthMiddleware $authMiddleware;
  private RateLimitMiddleware $rateLimitMiddleware;

  protected function setUp(): void
  {
    $this->cookieService = $this->createMock(CookieServiceInterface::class);
    $this->responseFactory = $this->createMock(ResponseFactoryInterface::class);
    $this->requestService = $this->createMock(RequestServiceInterface::class);
    $this->config = $this->createMock(Config::class);
    $this->responseFormatter = $this->createMock(ResponseFormatter::class);
    $this->loggerService = $this->createMock(LoggerServiceInterface::class);
    $this->handler = $this->createMock(RequestHandlerInterface::class);

    // RateLimiterFactory is final, so a real one with in-memory storage replaces Redis
    $this->rateLimiterFactory = new RateLimiterFactory(
      ['id' => 'test', 'policy' => 'fixed_window', 'limit' => 1, 'interval' => '1 minute'],
      new InMemoryStorage()
    );

    $this->authMiddleware = new AuthMiddleware(
      $this->cookieService,
      new AuthCookieConfig(self::COOKIE_NAME, true, true, SameSiteEnum::LAX, 0, '/'),
      $this->responseFactory,
    );

    $this->rateLimitMiddleware = new RateLimitMiddleware(
      $this->responseFactory,
      $this->requestService,
      $this->config,
      $this->rateLimiterFactory,
      $this->responseFormatter,
      $this->loggerService
    );
  }

  #[TestDox('AuthMiddleware: process answers 204 without the auth cookie and does not call the handler')]
  public function testAuthMiddlewareWithoutCookieAnswersNoContent(): void
  {
    $request = $this->createMock(ServerRequestInterface::class);
    $response = $this->createMock(ResponseInterface::class);
    $noContentResponse = $this->createMock(ResponseInterface::class);

    $this->cookieService->method('get')
      ->with(self::COOKIE_NAME)
      ->willReturn(null);
    $this->responseFactory->method('createResponse')->willReturn($response);
    $response->expects($this->once())
      ->method('withStatus')
      ->with(HttpStatusCode::NO_CONTENT->value)
      ->willReturn($noContentResponse);
    $this->handler->expects($this->never())->method('handle');

    $result = $this->authMiddleware->process($request, $this->handler);

    $this->assertSame($noContentResponse, $result);
  }

  #[TestDox('AuthMiddleware: process passes the request to the handler when the auth cookie exists')]
  public function testAuthMiddlewareWithCookieCallsHandler(): void
  {
    $request = $this->createMock(ServerRequestInterface::class);
    $response = $this->createMock(ResponseInterface::class);

    $this->cookieService->method('get')
      ->with(self::COOKIE_NAME)
      ->willReturn('refresh.token');
    $this->handler->expects($this->once())
      ->method('handle')
      ->with($request)
      ->willReturn($response);

    $result = $this->authMiddleware->process($request, $this->handler);

    $this->assertSame($response, $result);
  }

  #[TestDox('RateLimitMiddleware: process answers 429 tooManyRequests over the limit and does not call the handler')]
  public function testRateLimitMiddlewareOverLimitAnswersTooManyRequests(): void
  {
    $request = $this->makeRoutedRequest();
    $response = $this->createMock(ResponseInterface::class);
    $tooManyResponse = $this->createMock(ResponseInterface::class);
    $jsonResponse = $this->createMock(ResponseInterface::class);

    // Uses up the only allowed request for this route and client
    $this->rateLimiterFactory->create(self::ROUTE_NAME . '_' . self::CLIENT_IP)->consume();

    $this->responseFactory->method('createResponse')->willReturn($response);
    $response->expects($this->once())
      ->method('withStatus')
      ->with(HttpStatusCode::TOO_MANY_REQUESTS->value)
      ->willReturn($tooManyResponse);
    $this->responseFormatter->expects($this->once())
      ->method('asJson')
      ->with($tooManyResponse, ['general' => ['tooManyRequests']])
      ->willReturn($jsonResponse);
    $this->loggerService->expects($this->once())
      ->method('warning')
      ->with('Too many requests, request rejected', ['route' => self::ROUTE_NAME]);
    $this->handler->expects($this->never())->method('handle');

    $result = $this->rateLimitMiddleware->process($request, $this->handler);

    $this->assertSame($jsonResponse, $result);
  }

  #[TestDox('RateLimitMiddleware: process passes the request to the handler under the limit')]
  public function testRateLimitMiddlewareUnderLimitCallsHandler(): void
  {
    $request = $this->makeRoutedRequest();
    $response = $this->createMock(ResponseInterface::class);

    $this->handler->expects($this->once())
      ->method('handle')
      ->with($request)
      ->willReturn($response);
    $this->responseFormatter->expects($this->never())->method('asJson');

    $result = $this->rateLimitMiddleware->process($request, $this->handler);

    $this->assertSame($response, $result);
  }

  /** A request that carries the attributes Slim's routing adds, as RouteContext::fromRequest needs them. */
  private function makeRoutedRequest(): ServerRequestInterface|MockObject
  {
    $route = $this->createMock(RouteInterface::class);
    $route->method('getName')->willReturn(self::ROUTE_NAME);

    $attributes = [
      RouteContext::ROUTE => $route,
      RouteContext::ROUTE_PARSER => $this->createMock(RouteParserInterface::class),
      RouteContext::ROUTING_RESULTS => $this->createMock(RoutingResults::class),
      RouteContext::BASE_PATH => null,
    ];

    $request = $this->createMock(ServerRequestInterface::class);
    $request->method('getAttribute')
      ->willReturnCallback(fn(string $name) => $attributes[$name] ?? null);

    $this->config->method('get')
      ->with('trusted_proxies')
      ->willReturn([]);
    $this->requestService->method('getClientIp')
      ->with($request, [])
      ->willReturn(self::CLIENT_IP);

    return $request;
  }
}
