<?php

declare(strict_types=1);

namespace Test\Unit\Auth;

use JR\Tracker\DataObject\Config\AuthCookieConfig;
use JR\Tracker\DataObject\Config\TokenConfig;
use JR\Tracker\Entity\User\Contract\UserInterface;
use JR\Tracker\Entity\User\Contract\UserRoleTypeInterface;
use JR\Tracker\Enum\DomainContextEnum;
use JR\Tracker\Enum\HttpStatusCode;
use JR\Tracker\Enum\SameSiteEnum;
use JR\Tracker\Enum\UserRoleTypeEnum;
use JR\Tracker\Exception\ValidationException;
use JR\Tracker\Repository\Contract\UserRepositoryInterface;
use JR\Tracker\Strategy\Implementation\WebAuthStrategy;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class WebAuthStrategyTest extends TestCase
{
  private const string UUID = 'uuid-web-user';
  private const string PASSWORD = 'Password123';
  private const string WRONG_PASSWORD = 'Wrong123';

  private UserRepositoryInterface|MockObject $userRepository;
  private WebAuthStrategy $strategy;
  private string $passwordHash;

  protected function setUp(): void
  {
    $this->userRepository = $this->createMock(UserRepositoryInterface::class);

    $this->strategy = new WebAuthStrategy(
      new TokenConfig(900, 2000000000, 1000000600, 'HS256', 'access-key', 'refresh-key'),
      new AuthCookieConfig('web_refresh_token', true, true, SameSiteEnum::LAX, 0, '/'),
      $this->userRepository,
    );

    // Low cost keeps the tests fast; the cost does not change the verified behaviour
    $this->passwordHash = password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]);
  }

  #[TestDox('WebAuthStrategy: verifyUser rejects an unknown user with invalidCredentials and logs nothing')]
  public function testVerifyUserRejectsUnknownUser(): void
  {
    $this->userRepository->expects($this->never())->method('logLoginAttempt');
    $this->userRepository->expects($this->never())->method('checkAndRestrictLogin');

    $this->assertInvalidCredentials(null, self::PASSWORD);
  }

  #[TestDox('WebAuthStrategy: verifyUser logs a wrong password, checks the lockout and rejects with invalidCredentials')]
  public function testVerifyUserRejectsWrongPassword(): void
  {
    $user = $this->makeUser();

    $this->userRepository->expects($this->once())
      ->method('logLoginAttempt')
      ->with(DomainContextEnum::WEB, $user, false);
    $this->userRepository->expects($this->once())
      ->method('checkAndRestrictLogin')
      ->with(DomainContextEnum::WEB, $user);

    $this->assertInvalidCredentials($user, self::WRONG_PASSWORD);
  }

  #[TestDox('WebAuthStrategy: verifyUser rejects a restricted user with invalidCredentials even with the correct password')]
  public function testVerifyUserRejectsRestrictedUserWithCorrectPassword(): void
  {
    $user = $this->makeUser(restrictedUntil: new \DateTime('+10 minutes'));

    $this->userRepository->expects($this->never())->method('getRoleByIdUser');

    $this->assertInvalidCredentials($user, self::PASSWORD);
  }

  #[TestDox('WebAuthStrategy: verifyUser rejects a restricted user with a wrong password the same way, without logging')]
  public function testVerifyUserRejectsRestrictedUserWithWrongPassword(): void
  {
    $user = $this->makeUser(restrictedUntil: new \DateTime('+10 minutes'));

    $this->userRepository->expects($this->never())->method('logLoginAttempt');

    $this->assertInvalidCredentials($user, self::WRONG_PASSWORD);
  }

  #[TestDox('WebAuthStrategy: verifyUser does not reveal a disabled account to a wrong password')]
  public function testVerifyUserRejectsDisabledUserWithWrongPasswordAsInvalidCredentials(): void
  {
    $user = $this->makeUser(isDisabled: true);

    $this->userRepository->expects($this->once())->method('logLoginAttempt');

    $this->assertInvalidCredentials($user, self::WRONG_PASSWORD);
  }

  #[TestDox('WebAuthStrategy: verifyUser rejects a disabled account with 423 after a correct password')]
  public function testVerifyUserRejectsDisabledUserWithCorrectPassword(): void
  {
    $user = $this->makeUser(isDisabled: true);

    try {
      $this->strategy->verifyUser($user, self::PASSWORD);
      $this->fail('Expected ValidationException for a disabled account');
    } catch (ValidationException $e) {
      $this->assertSame(HttpStatusCode::LOCKED->value, $e->getCode());
      $this->assertArrayHasKey('general', $e->errors);
      $this->assertContains('accessDenied', $e->errors['general']);
    }
  }

  #[TestDox('WebAuthStrategy: verifyUser rejects an unverified email with 422 after a correct password')]
  public function testVerifyUserRejectsUnverifiedEmail(): void
  {
    $user = $this->makeUser(emailVerifiedAt: null);

    try {
      $this->strategy->verifyUser($user, self::PASSWORD);
      $this->fail('Expected ValidationException for an unverified email');
    } catch (ValidationException $e) {
      $this->assertSame(HttpStatusCode::UNPROCESSABLE_ENTITY->value, $e->getCode());
      $this->assertArrayHasKey('action', $e->errors);
      $this->assertContains('emailNotVerified', $e->errors['action']);
    }
  }

  #[TestDox('WebAuthStrategy: verifyUser rejects a user without the EDITOR role with 422 and logs the attempt')]
  public function testVerifyUserRejectsUserWithoutEditorRole(): void
  {
    $user = $this->makeUser();

    $this->userRepository->method('getRoleByIdUser')
      ->with(self::UUID)
      ->willReturn([$this->makeRole(UserRoleTypeEnum::AUDITOR)]);
    $this->userRepository->expects($this->once())
      ->method('logLoginAttempt')
      ->with(DomainContextEnum::WEB, $user, false);
    $this->userRepository->expects($this->once())
      ->method('checkAndRestrictLogin')
      ->with(DomainContextEnum::WEB, $user);

    try {
      $this->strategy->verifyUser($user, self::PASSWORD);
      $this->fail('Expected ValidationException for a missing EDITOR role');
    } catch (ValidationException $e) {
      $this->assertSame(HttpStatusCode::UNPROCESSABLE_ENTITY->value, $e->getCode());
      $this->assertArrayHasKey('general', $e->errors);
      $this->assertContains('accessDenied', $e->errors['general']);
    }
  }

  #[TestDox('WebAuthStrategy: verifyUser accepts a verified, enabled EDITOR with the correct password')]
  public function testVerifyUserAcceptsValidUser(): void
  {
    $user = $this->makeUser();

    $this->userRepository->method('getRoleByIdUser')
      ->with(self::UUID)
      ->willReturn([$this->makeRole(UserRoleTypeEnum::EDITOR)]);
    $this->userRepository->expects($this->never())->method('logLoginAttempt');

    $this->strategy->verifyUser($user, self::PASSWORD);
  }

  private function makeUser(
    ?\DateTime $restrictedUntil = null,
    bool $isDisabled = false,
    ?\DateTimeImmutable $emailVerifiedAt = new \DateTimeImmutable(),
  ): UserInterface|MockObject {
    $user = $this->createMock(UserInterface::class);
    $user->method('getUuid')->willReturn(self::UUID);
    $user->method('getPassword')->willReturn($this->passwordHash);
    $user->method('getWebLoginRestrictedUntil')->willReturn($restrictedUntil);
    $user->method('getIsDisabled')->willReturn($isDisabled);
    $user->method('getEmailVerifiedAt')->willReturn($emailVerifiedAt);

    return $user;
  }

  private function makeRole(UserRoleTypeEnum $role): UserRoleTypeInterface|MockObject
  {
    $userRole = $this->createMock(UserRoleTypeInterface::class);
    $userRole->method('getValue')->willReturn($role->value);

    return $userRole;
  }

  private function assertInvalidCredentials(?UserInterface $user, string $password): void
  {
    try {
      $this->strategy->verifyUser($user, $password);
      $this->fail('Expected ValidationException with invalidCredentials');
    } catch (ValidationException $e) {
      $this->assertSame(HttpStatusCode::UNAUTHORIZED->value, $e->getCode());
      $this->assertArrayHasKey('general', $e->errors);
      $this->assertContains('invalidCredentials', $e->errors['general']);
    }
  }
}
