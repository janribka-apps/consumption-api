<?php

declare(strict_types=1);

namespace Test\Unit\Auth;

use JR\Tracker\DataObject\Config\AdminAuthCookieConfig;
use JR\Tracker\DataObject\Config\AdminTokenConfig;
use JR\Tracker\Entity\User\Contract\UserInterface;
use JR\Tracker\Entity\User\Contract\UserRoleTypeInterface;
use JR\Tracker\Enum\DomainContextEnum;
use JR\Tracker\Enum\HttpStatusCode;
use JR\Tracker\Enum\SameSiteEnum;
use JR\Tracker\Enum\UserRoleTypeEnum;
use JR\Tracker\Exception\ValidationException;
use JR\Tracker\Repository\Contract\UserRepositoryInterface;
use JR\Tracker\Strategy\Implementation\AdminAuthStrategy;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AdminAuthStrategyTest extends TestCase
{
  private const string UUID = 'uuid-admin-user';
  private const string PASSWORD = 'Password123';

  private UserRepositoryInterface|MockObject $userRepository;
  private AdminAuthStrategy $strategy;
  private string $passwordHash;

  protected function setUp(): void
  {
    $this->userRepository = $this->createMock(UserRepositoryInterface::class);

    $this->strategy = new AdminAuthStrategy(
      new AdminTokenConfig(900, 2000000000, 1000000600, 'HS256', 'access-key', 'refresh-key'),
      new AdminAuthCookieConfig('admin_refresh_token', true, true, SameSiteEnum::LAX, 0, '/admin'),
      $this->userRepository,
    );

    // Low cost keeps the tests fast; the cost does not change the verified behaviour
    $this->passwordHash = password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]);
  }

  #[TestDox('AdminAuthStrategy: getCookieConfig returns a session cookie even with persistLogin=true')]
  public function testGetCookieConfigNeverHasExpiration(): void
  {
    $this->assertSame(0, $this->strategy->getCookieConfig(true)->expires);
    $this->assertSame(0, $this->strategy->getCookieConfig(false)->expires);
  }

  #[TestDox('AdminAuthStrategy: verifyUser rejects a user restricted for admin login with invalidCredentials')]
  public function testVerifyUserRejectsUserRestrictedForAdmin(): void
  {
    $user = $this->makeUser(new \DateTime('+10 minutes'));

    $this->userRepository->expects($this->never())->method('getRoleByIdUser');

    try {
      $this->strategy->verifyUser($user, self::PASSWORD);
      $this->fail('Expected ValidationException for a restricted admin login');
    } catch (ValidationException $e) {
      $this->assertSame(HttpStatusCode::UNAUTHORIZED->value, $e->getCode());
      $this->assertArrayHasKey('general', $e->errors);
      $this->assertContains('invalidCredentials', $e->errors['general']);
    }
  }

  #[TestDox('AdminAuthStrategy: verifyUser rejects an EDITOR without the ADMIN role with 422 and logs the attempt')]
  public function testVerifyUserRejectsEditorWithoutAdminRole(): void
  {
    $user = $this->makeUser();

    $this->userRepository->method('getRoleByIdUser')
      ->with(self::UUID)
      ->willReturn([$this->makeRole(UserRoleTypeEnum::EDITOR)]);
    $this->userRepository->expects($this->once())
      ->method('logLoginAttempt')
      ->with(DomainContextEnum::ADMIN, $user, false);
    $this->userRepository->expects($this->once())
      ->method('checkAndRestrictLogin')
      ->with(DomainContextEnum::ADMIN, $user);

    try {
      $this->strategy->verifyUser($user, self::PASSWORD);
      $this->fail('Expected ValidationException for a missing ADMIN role');
    } catch (ValidationException $e) {
      $this->assertSame(HttpStatusCode::UNPROCESSABLE_ENTITY->value, $e->getCode());
      $this->assertArrayHasKey('general', $e->errors);
      $this->assertContains('accessDenied', $e->errors['general']);
    }
  }

  #[TestDox('AdminAuthStrategy: verifyUser accepts a verified, enabled ADMIN with the correct password')]
  public function testVerifyUserAcceptsValidAdmin(): void
  {
    $user = $this->makeUser();

    $this->userRepository->method('getRoleByIdUser')
      ->with(self::UUID)
      ->willReturn([$this->makeRole(UserRoleTypeEnum::ADMIN)]);
    $this->userRepository->expects($this->never())->method('logLoginAttempt');

    $this->strategy->verifyUser($user, self::PASSWORD);
  }

  private function makeUser(?\DateTime $adminRestrictedUntil = null): UserInterface|MockObject
  {
    $user = $this->createMock(UserInterface::class);
    $user->method('getUuid')->willReturn(self::UUID);
    $user->method('getPassword')->willReturn($this->passwordHash);
    $user->method('getAdminLoginRestrictedUntil')->willReturn($adminRestrictedUntil);
    $user->method('getIsDisabled')->willReturn(false);
    $user->method('getEmailVerifiedAt')->willReturn(new \DateTimeImmutable());

    return $user;
  }

  private function makeRole(UserRoleTypeEnum $role): UserRoleTypeInterface|MockObject
  {
    $userRole = $this->createMock(UserRoleTypeInterface::class);
    $userRole->method('getValue')->willReturn($role->value);

    return $userRole;
  }
}
