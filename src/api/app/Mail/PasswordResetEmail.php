<?php

declare(strict_types=1);

namespace JR\Tracker\Mail;

use DateTime;
use JR\Tracker\Config;
use JR\Tracker\Entity\User\Contract\UserInterface;
use JR\Tracker\Service\Contract\EmailServiceInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;

class PasswordResetEmail
{
  public function __construct(
    private readonly Config $config,
    private readonly EmailServiceInterface $emailService
  ) {
  }

  public function send(UserInterface $user, callable $linkGenerator): void
  {
    $appName = $this->config->get('app_name');

    $expiresHours = 1;
    $email = $user->getEmail();
    $expirationDate = new DateTime(sprintf('+%d hours', $expiresHours), new \DateTimeZone('Europe/Prague'));
    $activationLink = $linkGenerator($user, $expiresHours);

    if (!isset($activationLink)) {
      return;
    }

    $message = (new TemplatedEmail())
      ->from($this->config->get('mailer.from'))
      ->to($email)
      ->subject("[$appName] Odkaz pro obnovení hesla")
      ->htmlTemplate('passwordResetEmailTemplate.html.twig')
      ->context(
        [
          'appName' => $appName,
          'resetLink' => $activationLink,
          'expirationDate' => $expirationDate->format('d. m. Y H:i'),
        ]
      );

    $this->emailService->send($message, 'password_reset', $user);
  }
}
