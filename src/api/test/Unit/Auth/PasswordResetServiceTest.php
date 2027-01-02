<?php

declare(strict_types=1);

namespace Test\Unit\Auth;

use JR\Tracker\Config;
use JR\Tracker\DataObject\Data\PasswordResetData;
use JR\Tracker\Entity\User\Contract\UserInterface;
use JR\Tracker\Entity\User\Contract\UserPasswordResetInterface;
use JR\Tracker\Entity\User\Implementation\UserPasswordReset;
use JR\Tracker\Enum\DomainContextEnum;
use JR\Tracker\Enum\HttpStatusCode;
use JR\Tracker\Exception\VerificationException;
use JR\Tracker\Mail\PasswordResetEmail;
use JR\Tracker\Repository\Contract\PasswordResetRepositoryInterface;
use JR\Tracker\Repository\Contract\UserRepositoryInterface;
use JR\Tracker\Service\Contract\HashServiceInterface;
use JR\Tracker\Service\Contract\LoggerServiceInterface;
use JR\Tracker\Service\Implementation\PasswordResetService;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PasswordResetServiceTest extends TestCase
{
  private Config|MockObject $config;
  private PasswordResetEmail|MockObject $passwordResetEmail;
  private UserRepositoryInterface|MockObject $userRepository;
  private PasswordResetRepositoryInterface|MockObject $passwordResetRepository;
  private HashServiceInterface|MockObject $hashService;
  private LoggerServiceInterface|MockObject $loggerService;
  private PasswordResetService $passwordResetService;

  protected function setUp(): void
  {
    $this->config = $this->createMock(Config::class);
    $this->passwordResetEmail = $this->createMock(PasswordResetEmail::class);
    $this->userRepository = $this->createMock(UserRepositoryInterface::class);
    $this->passwordResetRepository = $this->createMock(PasswordResetRepositoryInterface::class);
    $this->hashService = $this->createMock(HashServiceInterface::class);
    $this->loggerService = $this->createMock(LoggerServiceInterface::class);

    $this->passwordResetService = new PasswordResetService(
      $this->config,
      $this->passwordResetEmail,
      $this->userRepository,
      $this->passwordResetRepository,
      $this->hashService,
      $this->loggerService
    );
  }

  #[TestDox('PasswordResetService: attemptRequest sends email if user exists')]
  public function testAttemptRequestSendsEmailIfUserExists(): void
  {
    $email = 'test@example.com';
    $user = $this->createMock(UserInterface::class);

    $this->userRepository->expects($this->once())
      ->method('getByEmail')
      ->with($email)
      ->willReturn($user);

    $this->passwordResetEmail->expects($this->once())
      ->method('send')
      ->with($user, $this->anything());

    $this->passwordResetService->attemptRequest($email);
  }

  #[TestDox('PasswordResetService: attemptRequest executes dummy logic if user does not exist')]
  public function testAttemptRequestExecutesDummyLogicIfUserNotFound(): void
  {
    $email = 'nonexistent@example.com';

    $this->userRepository->expects($this->once())
      ->method('getByEmail')
      ->with($email)
      ->willReturn(null);

    $this->passwordResetEmail->expects($this->never())
      ->method('send');

    // Verifies the non-enumerable "dummy call" branch runs without crashing and does not send email.
    $this->passwordResetService->attemptRequest($email);
  }

  #[TestDox('PasswordResetService: attemptRequest sends email if user exists (repeat call is independent)')]
  public function testAttemptRequestSendsEmailIfUserExistsOnRepeatCall(): void
  {
    $email = 'test@example.com';
    $user = $this->createMock(UserInterface::class);

    $this->userRepository->expects($this->once())
      ->method('getByEmail')
      ->with($email)
      ->willReturn($user);

    $this->passwordResetEmail->expects($this->once())
      ->method('send')
      ->with($user, $this->anything());

    $this->passwordResetService->attemptRequest($email);
  }

  #[TestDox('PasswordResetService: attemptRequest executes dummy logic if user does not exist (repeat call is independent)')]
  public function testAttemptRequestExecutesDummyLogicIfUserNotFoundOnRepeatCall(): void
  {
    $email = 'nonexistent@example.com';

    $this->userRepository->expects($this->once())
      ->method('getByEmail')
      ->with($email)
      ->willReturn(null);

    $this->passwordResetEmail->expects($this->never())
      ->method('send');

    $this->passwordResetService->attemptRequest($email);
  }

  #[TestDox('PasswordResetService: attemptRequest logs the request of an existing user once with the user UUID')]
  public function testAttemptRequestLogsExistingUser(): void
  {
    $user = $this->createMock(UserInterface::class);
    $user->method('getUuid')->willReturn('uuid-reset-user');

    $this->userRepository->method('getByEmail')->willReturn($user);
    $this->loggerService->expects($this->once())
      ->method('info')
      ->with('Password reset requested', ['userUuid' => 'uuid-reset-user']);

    $this->passwordResetService->attemptRequest('test@example.com');
  }

  #[TestDox('PasswordResetService: attemptRequest logs only a warning without context for an unknown account')]
  public function testAttemptRequestLogsWarningForUnknownAccount(): void
  {
    $this->userRepository->method('getByEmail')->willReturn(null);
    $this->loggerService->expects($this->once())
      ->method('warning')
      ->with('Password reset requested for an unknown account', []);
    $this->loggerService->expects($this->never())->method('info');

    $this->passwordResetService->attemptRequest('nonexistent@example.com');
  }

  #[TestDox('PasswordResetService: attemptReset verifies token, hashes new password, and deletes the reset token')]
  public function testAttemptResetSuccess(): void
  {
    $email = 'test@example.com';
    $token = 'valid-token';
    $newPassword = 'NewPassword123!';
    $hashedPassword = 'hashed-new-password';

    $data = new PasswordResetData($newPassword, $newPassword, $token);

    $passwordResetToken = $this->createMock(UserPasswordResetInterface::class);
    $passwordResetToken->method('getEmail')->willReturn($email);
    $passwordResetToken->method('getIsExpired')->willReturn(false);

    $this->passwordResetRepository->expects($this->once())
      ->method('getByToken')
      ->with($token)
      ->willReturn($passwordResetToken);

    $user = $this->createMock(UserInterface::class);
    $user->method('getUuid')->willReturn('uuid-reset-user');
    $this->userRepository->expects($this->once())
      ->method('getByEmail')
      ->with($email)
      ->willReturn($user);

    $this->hashService->expects($this->once())
      ->method('hash')
      ->with($newPassword)
      ->willReturn($hashedPassword);

    $user->expects($this->once())
      ->method('setPassword')
      ->with($hashedPassword);

    $this->userRepository->expects($this->once())
      ->method('update')
      ->with($user);

    $this->passwordResetRepository->expects($this->once())
      ->method('delete')
      ->with($token);

    // A new password must end every existing session, web and admin
    $revokedDomains = [];
    $this->userRepository->expects($this->exactly(2))
      ->method('deleteRefreshTokes')
      ->willReturnCallback(function (string $idUser, DomainContextEnum $domain) use (&$revokedDomains): void {
        $this->assertSame('uuid-reset-user', $idUser);
        $revokedDomains[] = $domain;
      });

    // The exact context also proves that the email is not logged
    $this->loggerService->expects($this->once())
      ->method('info')
      ->with('Password reset completed', ['userUuid' => 'uuid-reset-user']);

    $this->passwordResetService->attemptReset($data);

    $this->assertSame([DomainContextEnum::WEB, DomainContextEnum::ADMIN], $revokedDomains);
  }

  #[TestDox('PasswordResetService: attemptReset rejects an unknown reset token')]
  public function testAttemptResetRejectsInvalidToken(): void
  {
    $token = 'unknown-token';
    $data = new PasswordResetData('NewPassword123!', 'NewPassword123!', $token);

    $this->passwordResetRepository->expects($this->once())
      ->method('getByToken')
      ->with($token)
      ->willReturn(null);

    $this->userRepository->expects($this->never())->method('getByEmail');
    $this->hashService->expects($this->never())->method('hash');

    try {
      $this->passwordResetService->attemptReset($data);
      $this->fail('Expected VerificationException for an invalid reset token');
    } catch (VerificationException $e) {
      $this->assertSame(HttpStatusCode::NOT_FOUND->value, $e->getCode());
      $this->assertArrayHasKey('tokenError', $e->errors);
      $this->assertContains('invalidToken', $e->errors['tokenError']);
    }
  }

  #[TestDox('PasswordResetService: attemptReset rejects an expired reset token')]
  public function testAttemptResetRejectsExpiredToken(): void
  {
    $token = 'expired-token';
    $data = new PasswordResetData('NewPassword123!', 'NewPassword123!', $token);

    $passwordResetToken = $this->createMock(UserPasswordResetInterface::class);
    $passwordResetToken->method('getIsExpired')->willReturn(true);

    $this->passwordResetRepository->expects($this->once())
      ->method('getByToken')
      ->with($token)
      ->willReturn($passwordResetToken);

    $this->userRepository->expects($this->never())->method('getByEmail');
    $this->hashService->expects($this->never())->method('hash');

    try {
      $this->passwordResetService->attemptReset($data);
      $this->fail('Expected VerificationException for an expired reset token');
    } catch (VerificationException $e) {
      $this->assertSame(HttpStatusCode::GONE->value, $e->getCode());
      $this->assertArrayHasKey('tokenError', $e->errors);
      $this->assertContains('expiredToken', $e->errors['tokenError']);
    }
  }

  #[TestDox('PasswordResetService: attemptReset rejects a valid token whose user no longer exists')]
  public function testAttemptResetRejectsTokenOfDeletedUser(): void
  {
    $email = 'deleted@example.com';
    $token = 'orphan-token';
    $data = new PasswordResetData('NewPassword123!', 'NewPassword123!', $token);

    $passwordResetToken = $this->createMock(UserPasswordResetInterface::class);
    $passwordResetToken->method('getEmail')->willReturn($email);
    $passwordResetToken->method('getIsExpired')->willReturn(false);

    $this->passwordResetRepository->method('getByToken')
      ->with($token)
      ->willReturn($passwordResetToken);
    $this->userRepository->expects($this->once())
      ->method('getByEmail')
      ->with($email)
      ->willReturn(null);

    $this->hashService->expects($this->never())->method('hash');
    $this->userRepository->expects($this->never())->method('update');
    $this->passwordResetRepository->expects($this->never())->method('delete');

    try {
      $this->passwordResetService->attemptReset($data);
      $this->fail('Expected VerificationException for a token of a deleted user');
    } catch (VerificationException $e) {
      $this->assertSame(HttpStatusCode::NOT_FOUND->value, $e->getCode());
      $this->assertArrayHasKey('tokenError', $e->errors);
      $this->assertContains('invalidToken', $e->errors['tokenError']);
    }
  }

  #[TestDox('PasswordResetService: the reset link renews an existing reset token instead of creating a new one')]
  public function testCreateLinkUpdatesExistingToken(): void
  {
    $email = 'test@example.com';
    $existingToken = (new UserPasswordReset())->setEmail($email);

    $this->passwordResetRepository->method('getByEmail')
      ->with($email)
      ->willReturn($existingToken);
    $this->passwordResetRepository->expects($this->once())
      ->method('update')
      ->with($this->identicalTo($existingToken));
    $this->passwordResetRepository->expects($this->never())->method('create');

    $link = $this->requestResetLink($email);

    $this->assertSame('https://app.example.com/reset-password/' . $existingToken->getToken(), $link);
  }

  #[TestDox('PasswordResetService: the reset link creates a new reset token and joins base URL, callback and token')]
  public function testCreateLinkCreatesNewToken(): void
  {
    $email = 'test@example.com';

    $this->passwordResetRepository->method('getByEmail')
      ->with($email)
      ->willReturn(null);

    $createdToken = null;
    $this->passwordResetRepository->expects($this->once())
      ->method('create')
      ->with($this->callback(function (UserPasswordResetInterface $token) use (&$createdToken) {
        $createdToken = $token;

        return true;
      }));
    $this->passwordResetRepository->expects($this->never())->method('update');

    $link = $this->requestResetLink($email);

    $this->assertInstanceOf(UserPasswordResetInterface::class, $createdToken);
    $this->assertSame($email, $createdToken->getEmail());
    // The trailing slash of client_app_url is removed so the URL has no double slash
    $this->assertSame('https://app.example.com/reset-password/' . $createdToken->getToken(), $link);
  }

  /** Runs attemptRequest for an existing user and returns the link the email would contain. */
  private function requestResetLink(string $email): string
  {
    $user = $this->createMock(UserInterface::class);
    $user->method('getEmail')->willReturn($email);

    $this->userRepository->method('getByEmail')
      ->with($email)
      ->willReturn($user);
    $this->config->method('get')
      ->willReturnCallback(fn(string $name) => [
        'client_app_url' => 'https://app.example.com/',
        'password_reset_callback_url' => '/reset-password/',
      ][$name]);

    $link = '';
    $this->passwordResetEmail->expects($this->once())
      ->method('send')
      ->willReturnCallback(function (UserInterface $user, callable $linkGenerator) use (&$link): void {
        $link = $linkGenerator($user, 1);
      });

    $this->passwordResetService->attemptRequest($email);

    return $link;
  }
}
