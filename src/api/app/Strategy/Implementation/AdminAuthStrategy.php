<?php

declare(strict_types=1);

namespace JR\Tracker\Strategy\Implementation;

use JR\Tracker\DataObject\Config\AdminAuthCookieConfig;
use JR\Tracker\DataObject\Config\AdminTokenConfig;
use JR\Tracker\DataObject\Config\AuthCookieConfig;
use JR\Tracker\DataObject\Config\TokenConfig;
use JR\Tracker\Entity\User\Contract\UserInterface;
use JR\Tracker\Enum\DomainContextEnum;
use JR\Tracker\Enum\HttpStatusCode;
use JR\Tracker\Enum\UserRoleTypeEnum;
use JR\Tracker\Exception\ValidationException;
use JR\Tracker\Repository\Contract\UserRepositoryInterface;
use JR\Tracker\Shared\Helper\UserRoleHelper;
use JR\Tracker\Strategy\Contract\AuthStrategyInterface;

class AdminAuthStrategy implements AuthStrategyInterface
{
  // Well-formed bcrypt hash with the same cost as HashService (12); only used to spend the same time on unknown users
  private const string DUMMY_PASSWORD_HASH = '$2y$12$Zx3QpL8vN2kR7tY1mW5cHeb9GfT4sVq1XzLr8NwD3jKy6PhU0oMcS';

  public function __construct(
    private readonly AdminTokenConfig $tokenConfig,
    private readonly AdminAuthCookieConfig $authCookieConfig,
    private readonly UserRepositoryInterface $userRepository,
  ) {
  }

  public function getTokenConfig(): TokenConfig
  {
    return $this->tokenConfig;
  }

  public function getCookieConfig(?bool $persistLogin = false, ?\DateTime $fixedExpiresAt = null): AuthCookieConfig
  {
    // For admin, we might always want session cookie, or respect persistLogin
    $expires = $persistLogin
      ? $this->tokenConfig->expRefresh
      : ($fixedExpiresAt?->getTimestamp() ?? $this->tokenConfig->expRefreshSession);

    return new AuthCookieConfig(
      $this->authCookieConfig->name,
      $this->authCookieConfig->secure,
      $this->authCookieConfig->httpOnly,
      $this->authCookieConfig->sameSite,
      $expires,
      $this->authCookieConfig->path
    );
  }

  public function verifyUser(?UserInterface $user, string $password): void
  {
    if (!isset($user)) {
      // Same bcrypt work as for an existing account, so the response time does not reveal whether it exists
      password_verify($password, self::DUMMY_PASSWORD_HASH); // @phpstan-ignore function.resultUnused (only for timing)

      throw new ValidationException(['general' => ['invalidCredentials']], HttpStatusCode::UNAUTHORIZED->value);
    }

    $isPasswordValid = password_verify($password, $user->getPassword());

    // During a lockout every attempt gets the same answer, so a correct password cannot be confirmed by guessing
    if ($user->getAdminLoginRestrictedUntil() && $user->getAdminLoginRestrictedUntil() > new \DateTime()) {
      throw new ValidationException(['general' => ['invalidCredentials']], HttpStatusCode::UNAUTHORIZED->value);
    }

    if (!$isPasswordValid) {
      $this->userRepository->logLoginAttempt(DomainContextEnum::ADMIN, $user, false);
      $this->userRepository->checkAndRestrictLogin(DomainContextEnum::ADMIN, $user);

      throw new ValidationException(['general' => ['invalidCredentials']], HttpStatusCode::UNAUTHORIZED->value);
    }

    // Account state is revealed only after a correct password
    if ($user->getIsDisabled()) {
      throw new ValidationException(['general' => ['accessDenied']], HttpStatusCode::LOCKED->value);
    }

    $emailVerifiedAt = $user->getEmailVerifiedAt();
    if (!isset($emailVerifiedAt)) {
      throw new ValidationException(['action' => ['emailNotVerified']], HttpStatusCode::UNPROCESSABLE_ENTITY->value);
    }

    $userRoles = $this->userRepository->getRoleByIdUser($user->getUuid());

    if (!UserRoleHelper::hasRole($userRoles, UserRoleTypeEnum::ADMIN)) {
      $this->userRepository->logLoginAttempt(DomainContextEnum::ADMIN, $user, false);
      $this->userRepository->checkAndRestrictLogin(DomainContextEnum::ADMIN, $user);

      throw new ValidationException(['general' => ['accessDenied']], HttpStatusCode::UNPROCESSABLE_ENTITY->value);
    }
  }
}
