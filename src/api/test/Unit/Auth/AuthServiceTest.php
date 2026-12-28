<?php

declare(strict_types=1);

namespace Test\Unit\Auth;

use JR\Tracker\DataObject\Config\AuthCookieConfig;
use JR\Tracker\DataObject\Config\TokenConfig;
use JR\Tracker\DataObject\Data\LoginUserData;
use JR\Tracker\DataObject\Data\RegisterUserData;
use JR\Tracker\Entity\User\Contract\UserInterface;
use JR\Tracker\Entity\User\Contract\UserTokenInterface;
use JR\Tracker\Enum\DomainContextEnum;
use JR\Tracker\Enum\HttpStatusCode;
use JR\Tracker\Enum\SameSiteEnum;
use JR\Tracker\Exception\ValidationException;
use JR\Tracker\Mail\SignUpEmail;
use JR\Tracker\Repository\Contract\UserRepositoryInterface;
use JR\Tracker\Service\Contract\CookieServiceInterface;
use JR\Tracker\Service\Contract\HashServiceInterface;
use JR\Tracker\Service\Contract\LoggerServiceInterface;
use JR\Tracker\Service\Contract\SessionServiceInterface;
use JR\Tracker\Service\Contract\TokenServiceInterface;
use JR\Tracker\Service\Contract\VerifyEmailServiceInterface;
use JR\Tracker\Service\Implementation\AuthService;
use JR\Tracker\Strategy\Contract\AuthStrategyFactoryInterface;
use JR\Tracker\Strategy\Contract\AuthStrategyInterface;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AuthServiceTest extends TestCase
{
  private const string EMAIL = 'test@example.com';
  private const string UUID = 'uuid-auth-user';
  private const string COOKIE_NAME = 'web_refresh_token';

  private UserRepositoryInterface|MockObject $userRepository;
  private HashServiceInterface|MockObject $hashService;
  private TokenServiceInterface|MockObject $tokenService;
  private CookieServiceInterface|MockObject $cookieService;
  private AuthStrategyFactoryInterface|MockObject $authStrategyFactory;
  private SessionServiceInterface|MockObject $sessionService;
  private SignUpEmail|MockObject $signUpEmail;
  private VerifyEmailServiceInterface|MockObject $verifyEmailService;
  private LoggerServiceInterface|MockObject $loggerService;
  private AuthService $authService;

  protected function setUp(): void
  {
    $this->userRepository = $this->createMock(UserRepositoryInterface::class);
    $this->hashService = $this->createMock(HashServiceInterface::class);
    $this->tokenService = $this->createMock(TokenServiceInterface::class);
    $this->cookieService = $this->createMock(CookieServiceInterface::class);
    $this->authStrategyFactory = $this->createMock(AuthStrategyFactoryInterface::class);
    $this->sessionService = $this->createMock(SessionServiceInterface::class);
    $this->signUpEmail = $this->createMock(SignUpEmail::class);
    $this->verifyEmailService = $this->createMock(VerifyEmailServiceInterface::class);
    $this->loggerService = $this->createMock(LoggerServiceInterface::class);

    $this->authService = new AuthService(
      $this->userRepository,
      $this->hashService,
      $this->tokenService,
      $this->cookieService,
      $this->authStrategyFactory,
      $this->sessionService,
      $this->signUpEmail,
      $this->verifyEmailService,
      $this->loggerService
    );
  }

  #[TestDox('AuthService: register hashes password, creates user and sends email')]
  public function testRegisterSuccess(): void
  {
    $data = new RegisterUserData('test@example.com', 'plain-password');
    $hashedPassword = 'hashed-password';

    $user = $this->createMock(UserInterface::class);

    // 1. Expect password hashing
    $this->hashService->expects($this->once())
      ->method('hash')
      ->with('plain-password')
      ->willReturn($hashedPassword);

    // 2. Expect user creation with hashed password
    $this->userRepository->expects($this->once())
      ->method('create')
      ->with($this->callback(function (RegisterUserData $passedData) use ($hashedPassword) {
        return $passedData->password === $hashedPassword;
      }))
      ->willReturn($user);

    // 3. Expect email to be sent with callable
    $this->signUpEmail->expects($this->once())
      ->method('send')
      ->with($user, $this->isInstanceOf(\Closure::class));

    $result = $this->authService->register($data);

    $this->assertSame($user, $result);
  }

  #[TestDox('AuthService: attemptLogin with a refresh cookie that is no longer in the DB revokes all refresh tokens')]
  public function testAttemptLoginWithStaleCookieRevokesAllRefreshTokens(): void
  {
    $this->stubLogin('stale.refresh.token');

    $this->userRepository->expects($this->once())
      ->method('refreshTokenExists')
      ->with('stale.refresh.token')
      ->willReturn(false);
    $this->userRepository->expects($this->once())
      ->method('deleteRefreshTokes')
      ->with(self::UUID, DomainContextEnum::WEB);
    $this->loggerService->expects($this->once())
      ->method('warning')
      ->with(
        'Refresh token reused, all sessions of the user in this domain were revoked',
        ['domain' => 'web', 'userUuid' => self::UUID]
      );

    $result = $this->authService->attemptLogin(new LoginUserData(self::EMAIL, 'Password123', false), DomainContextEnum::WEB);

    $this->assertSame(self::EMAIL, $result['email']);
  }

  #[TestDox('AuthService: attemptLogin with a refresh cookie that is still in the DB keeps the other refresh tokens')]
  public function testAttemptLoginWithKnownCookieKeepsRefreshTokens(): void
  {
    $this->stubLogin('known.refresh.token');

    $this->userRepository->expects($this->once())
      ->method('refreshTokenExists')
      ->with('known.refresh.token')
      ->willReturn(true);
    $this->userRepository->expects($this->never())->method('deleteRefreshTokes');

    $result = $this->authService->attemptLogin(new LoginUserData(self::EMAIL, 'Password123', false), DomainContextEnum::WEB);

    $this->assertSame(self::EMAIL, $result['email']);
  }

  #[TestDox('AuthService: attemptLogin of an unknown account logs the failed login with a null UUID and rethrows')]
  public function testAttemptLoginOfUnknownAccountLogsFailure(): void
  {
    $this->stubFailingStrategy();
    $this->userRepository->method('getByEmail')->willReturn(null);

    // The exact context also proves that the email is not logged
    $this->loggerService->expects($this->once())
      ->method('warning')
      ->with('Login failed', [
        'domain' => 'web',
        'userUuid' => null,
        'errors' => ['general' => ['invalidCredentials']],
      ]);

    $this->assertLoginRejected();
  }

  #[TestDox('AuthService: attemptLogin also logs the login restriction when the attempt triggers it')]
  public function testAttemptLoginLogsLoginRestriction(): void
  {
    $this->stubFailingStrategy();
    $user = $this->createMock(UserInterface::class);
    $user->method('getUuid')->willReturn(self::UUID);
    $user->method('getLoginRestrictedUntil')
      ->with(DomainContextEnum::WEB)
      ->willReturnOnConsecutiveCalls(null, new \DateTime('+15 minutes'));
    $this->userRepository->method('getByEmail')->willReturn($user);

    $logged = [];
    $this->loggerService->method('warning')
      ->willReturnCallback(function (string $message, array $context) use (&$logged): void {
        $logged[$message] = $context;
      });

    $this->assertLoginRejected();

    $restrictedMessage = 'Login temporarily restricted after repeated failed attempts';
    $this->assertSame(['Login failed', $restrictedMessage], array_keys($logged));
    $this->assertSame(['domain' => 'web', 'userUuid' => self::UUID], $logged[$restrictedMessage]);
  }

  #[TestDox('AuthService: attemptRefreshToken with a reused token revokes all refresh tokens of its user')]
  public function testAttemptRefreshTokenReuseRevokesAllRefreshTokens(): void
  {
    $user = $this->stubStrategyAndUser();
    $this->stubReusedRefreshToken();

    $this->userRepository->method('getByEmail')
      ->with(self::EMAIL)
      ->willReturn($user);
    $this->userRepository->expects($this->once())
      ->method('deleteRefreshTokes')
      ->with(self::UUID, DomainContextEnum::WEB);
    $this->loggerService->expects($this->once())
      ->method('warning')
      ->with(
        'Refresh token reused, all sessions of the user in this domain were revoked',
        ['domain' => 'web', 'userUuid' => self::UUID]
      );

    $this->assertRefreshForbidden('noUser');
  }

  #[TestDox('AuthService: attemptRefreshToken with a reused token of a deleted user rejects without revoking anything')]
  public function testAttemptRefreshTokenReuseOfDeletedUserRejects(): void
  {
    $this->stubStrategyAndUser();
    $this->stubReusedRefreshToken();

    $this->userRepository->method('getByEmail')
      ->with(self::EMAIL)
      ->willReturn(null);
    $this->userRepository->expects($this->never())->method('deleteRefreshTokes');

    $this->assertRefreshForbidden('noUser');
  }

  #[TestDox('AuthService: attemptRefreshToken deletes the stored token and rejects it when the JWT cannot be decoded')]
  public function testAttemptRefreshTokenRejectsUndecodableToken(): void
  {
    $user = $this->stubStrategyAndUser();

    $userToken = $this->createMock(UserTokenInterface::class);
    $userToken->method('getUser')->willReturn($user);
    $userToken->method('getPersistent')->willReturn(false);
    $userToken->method('getExpiresAt')->willReturn(new \DateTime('+10 minutes'));

    $this->cookieService->method('get')->willReturn('broken.refresh.token');
    $this->userRepository->method('getUserTokenByRefreshToken')
      ->with('broken.refresh.token', DomainContextEnum::WEB)
      ->willReturn($userToken);
    $this->tokenService->method('decodeToken')->willReturn(null);

    $this->userRepository->expects($this->once())
      ->method('deleteRefreshToken')
      ->with(self::UUID, DomainContextEnum::WEB);
    $this->tokenService->expects($this->never())->method('createAccessToken');

    $this->assertRefreshForbidden('invalidToken');
  }

  #[TestDox('AuthService: attemptLogout without a refresh cookie answers noCookie')]
  public function testAttemptLogoutWithoutCookie(): void
  {
    $this->stubStrategyAndUser();

    $this->cookieService->method('get')->willReturn(null);
    $this->userRepository->expects($this->never())->method('getByRefreshToken');

    try {
      $this->authService->attemptLogout(DomainContextEnum::WEB);
      $this->fail('Expected ValidationException without a refresh cookie');
    } catch (ValidationException $e) {
      $this->assertSame(HttpStatusCode::NO_CONTENT->value, $e->getCode());
      $this->assertArrayHasKey('noContent', $e->errors);
      $this->assertContains('noCookie', $e->errors['noContent']);
    }
  }

  #[TestDox('AuthService: attemptLogout with an unknown refresh token deletes the cookie, destroys the session and answers noUser')]
  public function testAttemptLogoutWithUnknownToken(): void
  {
    $this->stubStrategyAndUser();

    $this->cookieService->method('get')->willReturn('unknown.refresh.token');
    $this->userRepository->method('getByRefreshToken')
      ->with('unknown.refresh.token', DomainContextEnum::WEB)
      ->willReturn(null);
    $this->sessionService->method('isActive')->willReturn(true);

    $this->cookieService->expects($this->once())
      ->method('delete')
      ->with(self::COOKIE_NAME, $this->anything());
    $this->sessionService->expects($this->once())->method('destroy');
    $this->userRepository->expects($this->never())->method('deleteRefreshToken');

    try {
      $this->authService->attemptLogout(DomainContextEnum::WEB);
      $this->fail('Expected ValidationException for an unknown refresh token');
    } catch (ValidationException $e) {
      $this->assertSame(HttpStatusCode::FORBIDDEN->value, $e->getCode());
      $this->assertArrayHasKey('forbidden', $e->errors);
      $this->assertContains('noUser', $e->errors['forbidden']);
    }
  }

  /** Stubs a WEB strategy and returns the fixture user. */
  private function stubStrategyAndUser(): UserInterface|MockObject
  {
    $strategy = $this->createMock(AuthStrategyInterface::class);
    $strategy->method('getTokenConfig')
      ->willReturn(new TokenConfig(900, 2000000000, 1000000600, 'HS256', 'access-key', 'refresh-key'));
    $strategy->method('getCookieConfig')
      ->willReturn(new AuthCookieConfig(self::COOKIE_NAME, true, true, SameSiteEnum::LAX, 0, '/'));

    $this->authStrategyFactory->method('create')
      ->with(DomainContextEnum::WEB)
      ->willReturn($strategy);

    $user = $this->createMock(UserInterface::class);
    $user->method('getUuid')->willReturn(self::UUID);
    $user->method('getEmail')->willReturn(self::EMAIL);

    return $user;
  }

  private function stubLogin(string $refreshCookie): void
  {
    $user = $this->stubStrategyAndUser();

    $this->userRepository->method('getByEmail')
      ->with(self::EMAIL)
      ->willReturn($user);
    $this->userRepository->method('getRoleByIdUser')->willReturn([]);
    $this->cookieService->method('get')->willReturn($refreshCookie);
    $this->tokenService->method('createRefreshToken')->willReturn('new.refresh.token');
    $this->tokenService->method('createAccessToken')->willReturn('access.token');
    $this->sessionService->method('isActive')->willReturn(true);
  }

  private function stubFailingStrategy(): void
  {
    $strategy = $this->createMock(AuthStrategyInterface::class);
    $strategy->method('verifyUser')
      ->willThrowException(new ValidationException(
        ['general' => ['invalidCredentials']],
        HttpStatusCode::UNAUTHORIZED->value
      ));

    $this->authStrategyFactory->method('create')
      ->with(DomainContextEnum::WEB)
      ->willReturn($strategy);
  }

  private function assertLoginRejected(): void
  {
    try {
      $this->authService->attemptLogin(new LoginUserData(self::EMAIL, 'WrongPassword', false), DomainContextEnum::WEB);
      $this->fail('Expected ValidationException for a failed login');
    } catch (ValidationException $e) {
      $this->assertSame(HttpStatusCode::UNAUTHORIZED->value, $e->getCode());
      $this->assertContains('invalidCredentials', $e->errors['general']);
    }
  }

  /** A valid refresh JWT whose DB row is gone, i.e. a token that was already rotated or revoked. */
  private function stubReusedRefreshToken(): void
  {
    $this->cookieService->method('get')->willReturn('reused.refresh.token');
    $this->userRepository->method('getUserTokenByRefreshToken')
      ->with('reused.refresh.token', DomainContextEnum::WEB)
      ->willReturn(null);
    $this->tokenService->method('decodeToken')
      ->willReturn((object) ['uuid' => self::UUID, 'email' => self::EMAIL]);
  }

  private function assertRefreshForbidden(string $errorKey): void
  {
    try {
      $this->authService->attemptRefreshToken(DomainContextEnum::WEB);
      $this->fail('Expected ValidationException with ' . $errorKey);
    } catch (ValidationException $e) {
      $this->assertSame(HttpStatusCode::FORBIDDEN->value, $e->getCode());
      $this->assertArrayHasKey('forbidden', $e->errors);
      $this->assertContains($errorKey, $e->errors['forbidden']);
    }
  }
}
