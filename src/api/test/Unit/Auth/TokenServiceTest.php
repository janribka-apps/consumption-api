<?php

declare(strict_types=1);

namespace Test\Unit\Auth;

use JR\Tracker\DataObject\Config\TokenConfig;
use JR\Tracker\Entity\User\Contract\UserInterface;
use JR\Tracker\Enum\HttpStatusCode;
use JR\Tracker\Enum\UserRoleTypeEnum;
use JR\Tracker\Service\Implementation\TokenService;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

class TokenServiceTest extends TestCase
{
  private const string UUID = 'uuid-token-user';
  private const string EMAIL = 'token@example.com';
  // HS256 keys must have at least 256 bits
  private const string ACCESS_KEY = 'access-key-for-unit-tests-0123456789';
  private const string REFRESH_KEY = 'refresh-key-for-unit-tests-0123456789';

  private ResponseFactoryInterface|MockObject $responseFactory;
  private TokenService $tokenService;
  private TokenConfig $tokenConfig;
  private UserInterface|MockObject $user;

  protected function setUp(): void
  {
    $this->responseFactory = $this->createMock(ResponseFactoryInterface::class);

    $this->tokenService = new TokenService(
      $this->responseFactory
    );

    $this->tokenConfig = new TokenConfig(time() + 900, time() + 3600, time() + 600, 'HS256', self::ACCESS_KEY, self::REFRESH_KEY);

    $this->user = $this->createMock(UserInterface::class);
    $this->user->method('getUuid')->willReturn(self::UUID);
    $this->user->method('getEmail')->willReturn(self::EMAIL);
  }

  #[TestDox('TokenService: decodeToken reads back the uuid and email of a refresh token')]
  public function testRefreshTokenRoundTrip(): void
  {
    $token = $this->tokenService->createRefreshToken($this->user, $this->tokenConfig, time() + 60);

    $decoded = $this->tokenService->decodeToken($token, self::REFRESH_KEY, 'HS256');

    $this->assertSame(self::UUID, $decoded->uuid);
    $this->assertSame(self::EMAIL, $decoded->email);
  }

  #[TestDox('TokenService: decodeToken returns null for a wrong key and for an expired token')]
  public function testDecodeTokenReturnsNullForWrongKeyAndExpiredToken(): void
  {
    $validToken = $this->tokenService->createRefreshToken($this->user, $this->tokenConfig, time() + 60);
    $expiredToken = $this->tokenService->createRefreshToken($this->user, $this->tokenConfig, time() - 60);

    $this->assertNull($this->tokenService->decodeToken($validToken, 'another-key-for-unit-tests-0123456789', 'HS256'));
    $this->assertNull($this->tokenService->decodeToken($expiredToken, self::REFRESH_KEY, 'HS256'));
  }

  #[TestDox('TokenService: verifyJWT answers 401 without a Bearer header and does not call the handler')]
  public function testVerifyJwtRejectsMissingHeader(): void
  {
    $request = $this->makeRequest('');
    $response = $this->createMock(ResponseInterface::class);

    $this->responseFactory->expects($this->once())
      ->method('createResponse')
      ->with(HttpStatusCode::UNAUTHORIZED->value)
      ->willReturn($response);

    $handler = $this->createMock(RequestHandlerInterface::class);
    $handler->expects($this->never())->method('handle');

    $result = $this->tokenService->verifyJWT($request, $handler, $this->tokenConfig);

    $this->assertSame($response, $result);
  }

  #[TestDox('TokenService: verifyJWT answers 403 for an invalid token and does not call the handler')]
  public function testVerifyJwtRejectsInvalidToken(): void
  {
    $request = $this->makeRequest('Bearer not.a.valid.token');
    $response = $this->createMock(ResponseInterface::class);

    $this->responseFactory->expects($this->once())
      ->method('createResponse')
      ->with(HttpStatusCode::FORBIDDEN->value)
      ->willReturn($response);

    $handler = $this->createMock(RequestHandlerInterface::class);
    $handler->expects($this->never())->method('handle');

    $result = $this->tokenService->verifyJWT($request, $handler, $this->tokenConfig);

    $this->assertSame($response, $result);
  }

  #[TestDox('TokenService: verifyJWT passes the uuid and roles of a valid access token to the handler')]
  public function testVerifyJwtPassesValidTokenToHandler(): void
  {
    $roles = [UserRoleTypeEnum::EDITOR->value];
    $accessToken = $this->tokenService->createAccessToken($this->user, $roles, $this->tokenConfig);
    $request = $this->makeRequest('Bearer ' . $accessToken);

    $attributes = [];
    $request->method('withAttribute')
      ->willReturnCallback(function (string $name, mixed $value) use (&$attributes, $request) {
        $attributes[$name] = $value;

        return $request;
      });

    $response = $this->createMock(ResponseInterface::class);
    $handler = $this->createMock(RequestHandlerInterface::class);
    $handler->expects($this->once())
      ->method('handle')
      ->with($request)
      ->willReturn($response);
    $this->responseFactory->expects($this->never())->method('createResponse');

    $result = $this->tokenService->verifyJWT($request, $handler, $this->tokenConfig);

    $this->assertSame($response, $result);
    $this->assertSame(self::UUID, $attributes['uuid']);
    $this->assertSame($roles, $attributes['roles']);
  }

  private function makeRequest(string $authHeader): ServerRequestInterface|MockObject
  {
    $request = $this->createMock(ServerRequestInterface::class);
    $request->method('getHeaderLine')
      ->with('HTTP_AUTHORIZATION')
      ->willReturn($authHeader);

    return $request;
  }
}
