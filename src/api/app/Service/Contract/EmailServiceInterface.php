<?php

declare(strict_types=1);

namespace JR\Tracker\Service\Contract;

use JR\Tracker\Entity\User\Contract\UserInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

interface EmailServiceInterface
{
  /**
   * Render and send an email to a user and log whether the server accepted it
   * @param TemplatedEmail $message
   * @param string $emailType Type of the email for the log, e.g. "sign_up"
   * @param UserInterface $user
   * @return void
   * @throws TransportExceptionInterface The server refused the email or can't be reached; already logged
   */
  public function send(TemplatedEmail $message, string $emailType, UserInterface $user): void;
}
