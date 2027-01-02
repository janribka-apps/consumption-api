<?php

declare(strict_types=1);

namespace Test\Unit\Auth;

use JR\Tracker\Config;
use JR\Tracker\Entity\User\Contract\UserInterface;
use JR\Tracker\Entity\User\Contract\UserVerifyEmailInterface;
use JR\Tracker\Entity\User\Implementation\UserVerifyEmail;
use JR\Tracker\Enum\HttpStatusCode;
use JR\Tracker\Exception\VerificationException;
use JR\Tracker\Mail\SignUpEmail;
use JR\Tracker\Repository\Contract\UserRepositoryInterface;
use JR\Tracker\Repository\Contract\VerifyEmailRepositoryInterface;
use JR\Tracker\Service\Contract\LoggerServiceInterface;
use JR\Tracker\Service\Implementation\VerifyEmailService;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class VerifyEmailServiceTest extends TestCase
{
  private Config|MockObject $config;
  private UserRepositoryInterface|MockObject $userRepository;
  private VerifyEmailRepositoryInterface|MockObject $verifyEmailRepository;
  private SignUpEmail|MockObject $signUpEmail;
  private LoggerServiceInterface|MockObject $loggerService;
  private VerifyEmailService $verifyEmailService;

  protected function setUp(): void
  {
    $this->config = $this->createMock(Config::class);
    $this->userRepository = $this->createMock(UserRepositoryInterface::class);
    $this->verifyEmailRepository = $this->createMock(VerifyEmailRepositoryInterface::class);
    $this->signUpEmail = $this->createMock(SignUpEmail::class);
    $this->loggerService = $this->createMock(LoggerServiceInterface::class);

    $this->verifyEmailService = new VerifyEmailService(
      $this->config,
      $this->userRepository,
      $this->verifyEmailRepository,
      $this->signUpEmail,
      $this->loggerService
    );
  }

  #[TestDox('VerifyEmailService: attemptResend sends email if user exists')]
  public function testAttemptResendSuccess(): void
  {
    $email = 'test@example.com';
    $user = $this->createMock(UserInterface::class);

    $this->userRepository->expects($this->once())
      ->method('getByEmail')
      ->with($email)
      ->willReturn($user);

    $this->signUpEmail->expects($this->once())
      ->method('send')
      ->with($user, $this->anything());

    $this->verifyEmailService->attemptResend($email);
  }

  #[TestDox('VerifyEmailService: attemptResend executes dummy logic if user does not exist')]
  public function testAttemptResendUserNotFound(): void
  {
    $email = 'nonexistent@example.com';

    $this->userRepository->expects($this->once())
      ->method('getByEmail')
      ->with($email)
      ->willReturn(null);

    $this->signUpEmail->expects($this->never())
      ->method('send');
    $this->loggerService->expects($this->once())
      ->method('warning')
      ->with('Verification email requested for an unknown account', []);
    $this->loggerService->expects($this->never())->method('info');

    $this->verifyEmailService->attemptResend($email);
  }

  #[TestDox('VerifyEmailService: attemptResend executes dummy logic if user is already verified')]
  public function testAttemptResendUserAlreadyVerified(): void
  {
    $email = 'verified@example.com';
    $user = $this->createMock(UserInterface::class);
    $user->method('getEmailVerifiedAt')->willReturn(new \DateTimeImmutable());
    $user->method('getUuid')->willReturn('uuid-verified-user');

    $this->userRepository->expects($this->once())
      ->method('getByEmail')
      ->with($email)
      ->willReturn($user);

    $this->signUpEmail->expects($this->never())
      ->method('send');
    $this->loggerService->expects($this->once())
      ->method('info')
      ->with('Verification email requested for a verified account', ['userUuid' => 'uuid-verified-user']);
    $this->loggerService->expects($this->never())->method('warning');

    $this->verifyEmailService->attemptResend($email);
  }

  #[TestDox('VerifyEmailService: attemptVerify deletes the token, marks the email as verified and saves the user')]
  public function testAttemptVerifySuccess(): void
  {
    $email = 'test@example.com';
    $token = 'valid-token';
    $this->stubVerificationToken($token, $email, false);

    $user = $this->createMock(UserInterface::class);
    $this->userRepository->expects($this->once())
      ->method('getByEmail')
      ->with($email)
      ->willReturn($user);

    $this->userRepository->expects($this->once())
      ->method('deleteVerificationToken')
      ->with($token);
    $user->expects($this->once())->method('setEmailVerifiedAt');
    $this->userRepository->expects($this->once())
      ->method('update')
      ->with($user);

    $this->verifyEmailService->attemptVerify($token);
  }

  #[TestDox('VerifyEmailService: attemptVerify rejects an unknown token')]
  public function testAttemptVerifyRejectsInvalidToken(): void
  {
    $this->userRepository->method('getVerificationToken')
      ->with('unknown-token')
      ->willReturn(null);

    $this->userRepository->expects($this->never())->method('deleteVerificationToken');

    $this->assertVerifyFails('unknown-token', HttpStatusCode::NOT_FOUND->value, 'invalidToken');
  }

  #[TestDox('VerifyEmailService: attemptVerify rejects an expired token')]
  public function testAttemptVerifyRejectsExpiredToken(): void
  {
    $this->stubVerificationToken('expired-token', 'test@example.com', true);

    $this->userRepository->expects($this->never())->method('getByEmail');
    $this->userRepository->expects($this->never())->method('deleteVerificationToken');

    $this->assertVerifyFails('expired-token', HttpStatusCode::GONE->value, 'expiredToken');
  }

  #[TestDox('VerifyEmailService: attemptVerify rejects a valid token whose user no longer exists and keeps the token')]
  public function testAttemptVerifyRejectsTokenOfDeletedUser(): void
  {
    $email = 'deleted@example.com';
    $this->stubVerificationToken('orphan-token', $email, false);

    $this->userRepository->expects($this->once())
      ->method('getByEmail')
      ->with($email)
      ->willReturn(null);
    $this->userRepository->expects($this->never())->method('deleteVerificationToken');
    $this->userRepository->expects($this->never())->method('update');

    $this->assertVerifyFails('orphan-token', HttpStatusCode::NOT_FOUND->value, 'invalidToken');
  }

  #[TestDox('VerifyEmailService: createLink renews an active token instead of creating a new one')]
  public function testCreateLinkUpdatesActiveToken(): void
  {
    $email = 'test@example.com';
    $activeToken = (new UserVerifyEmail())->setEmail($email);
    $this->stubLinkConfig();

    $this->verifyEmailRepository->method('getActiveTokenByEmail')
      ->with($email)
      ->willReturn($activeToken);
    $this->verifyEmailRepository->expects($this->once())
      ->method('updateVerifyEmail')
      ->with($this->identicalTo($activeToken));
    $this->verifyEmailRepository->expects($this->never())->method('createVerifyEmail');

    $link = $this->verifyEmailService->createLink($this->makeUser($email), 24);

    $this->assertSame('https://app.example.com/verify-email/' . $activeToken->getToken(), $link);
  }

  #[TestDox('VerifyEmailService: createLink creates a new token and joins base URL, callback and token')]
  public function testCreateLinkCreatesNewToken(): void
  {
    $email = 'test@example.com';
    $this->stubLinkConfig();

    $this->verifyEmailRepository->method('getActiveTokenByEmail')
      ->with($email)
      ->willReturn(null);

    $createdToken = null;
    $this->verifyEmailRepository->expects($this->once())
      ->method('createVerifyEmail')
      ->with($this->callback(function (UserVerifyEmailInterface $token) use (&$createdToken) {
        $createdToken = $token;

        return true;
      }));
    $this->verifyEmailRepository->expects($this->never())->method('updateVerifyEmail');

    $link = $this->verifyEmailService->createLink($this->makeUser($email), 24);

    $this->assertInstanceOf(UserVerifyEmail::class, $createdToken);
    $this->assertSame($email, $createdToken->getEmail());
    $this->assertSame('https://app.example.com/verify-email/' . $createdToken->getToken(), $link);
  }

  private function stubVerificationToken(string $token, string $email, bool $isExpired): void
  {
    $verificationToken = $this->createMock(UserVerifyEmail::class);
    $verificationToken->method('getToken')->willReturn($token);
    $verificationToken->method('getEmail')->willReturn($email);
    $verificationToken->method('getIsExpired')->willReturn($isExpired);

    $this->userRepository->method('getVerificationToken')
      ->with($token)
      ->willReturn($verificationToken);
  }

  private function stubLinkConfig(): void
  {
    // The trailing slash of client_app_url is removed so the URL has no double slash
    $this->config->method('get')
      ->willReturnCallback(fn(string $name) => [
        'client_app_url' => 'https://app.example.com/',
        'verify_email_callback_url' => '/verify-email/',
      ][$name]);
  }

  private function makeUser(string $email): UserInterface|MockObject
  {
    $user = $this->createMock(UserInterface::class);
    $user->method('getEmail')->willReturn($email);

    return $user;
  }

  private function assertVerifyFails(string $token, int $expectedCode, string $expectedKey): void
  {
    try {
      $this->verifyEmailService->attemptVerify($token);
      $this->fail('Expected VerificationException with ' . $expectedKey);
    } catch (VerificationException $e) {
      $this->assertSame($expectedCode, $e->getCode());
      $this->assertArrayHasKey('tokenError', $e->errors);
      $this->assertContains($expectedKey, $e->errors['tokenError']);
    }
  }
}
