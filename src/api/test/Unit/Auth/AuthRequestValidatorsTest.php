<?php

declare(strict_types=1);

namespace Test\Unit\Auth;

use JR\Tracker\Enum\HttpStatusCode;
use JR\Tracker\Exception\ValidationException;
use JR\Tracker\RequestValidator\Auth\UserLoginRequestValidator;
use JR\Tracker\RequestValidator\PasswordReset\RequestPasswordResetRequestValidator;
use JR\Tracker\RequestValidator\PasswordReset\ResetPasswordRequestValidator;
use JR\Tracker\RequestValidator\Request\Contract\RequestValidatorInterface;
use JR\Tracker\RequestValidator\VerifyEmail\ResendVerificationRequestValidator;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

class AuthRequestValidatorsTest extends TestCase
{
  #[TestDox('UserLoginRequestValidator: validate requires email and password')]
  public function testLoginRequiresEmailAndPassword(): void
  {
    $errors = $this->validationErrors(new UserLoginRequestValidator(), ['email' => '', 'password' => '']);

    $this->assertContains('required', $errors[0]['email']);
    $this->assertContains('required', $errors[0]['password']);
  }

  #[TestDox('ResetPasswordRequestValidator: validate reports every rule a weak password breaks')]
  public function testResetPasswordReportsWeakPasswordRules(): void
  {
    $errors = $this->validationErrors(
      new ResetPasswordRequestValidator(),
      ['password' => 'abc', 'confirmPassword' => 'abc', 'token' => 'reset-token']
    );

    $this->assertSame(['password.uppercase', 'password.number', 'password.tooShort'], $errors[0]['password']);
    $this->assertArrayNotHasKey('confirmPassword', $errors[0]);
  }

  #[TestDox('ResetPasswordRequestValidator: validate rejects a confirmation that differs from the password')]
  public function testResetPasswordRejectsMismatch(): void
  {
    $errors = $this->validationErrors(
      new ResetPasswordRequestValidator(),
      ['password' => 'Password123', 'confirmPassword' => 'Password124', 'token' => 'reset-token']
    );

    $this->assertContains('password.mismatch', $errors[0]['confirmPassword']);
    $this->assertArrayNotHasKey('password', $errors[0]);
  }

  #[TestDox('RequestPasswordResetRequestValidator: validate requires email')]
  public function testRequestPasswordResetRequiresEmail(): void
  {
    $errors = $this->validationErrors(new RequestPasswordResetRequestValidator(), []);

    $this->assertContains('required', $errors[0]['email']);
  }

  #[TestDox('ResendVerificationRequestValidator: validate requires email')]
  public function testResendVerificationRequiresEmail(): void
  {
    $errors = $this->validationErrors(new ResendVerificationRequestValidator(), []);

    // This validator does not wrap the field errors in a list, unlike the other validators
    $this->assertContains('required', $errors['email']);
  }

  private function validationErrors(RequestValidatorInterface $validator, array $data): array
  {
    try {
      $validator->validate($data);
      $this->fail('Expected ValidationException');
    } catch (ValidationException $e) {
      $this->assertSame(HttpStatusCode::BAD_REQUEST->value, $e->getCode());
      $this->assertArrayHasKey('validationError', $e->errors);

      return $e->errors['validationError'];
    }
  }
}
