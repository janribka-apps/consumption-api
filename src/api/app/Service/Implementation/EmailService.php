<?php

declare(strict_types=1);

namespace JR\Tracker\Service\Implementation;

use JR\Tracker\Entity\User\Contract\UserInterface;
use JR\Tracker\Service\Contract\EmailServiceInterface;
use JR\Tracker\Service\Contract\LoggerServiceInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\BodyRendererInterface;

class EmailService implements EmailServiceInterface
{
  public function __construct(
    private readonly TransportInterface $transport,
    private readonly BodyRendererInterface $renderer,
    private readonly LoggerServiceInterface $loggerService,
  ) {
  }

  public function send(TemplatedEmail $message, string $emailType, UserInterface $user): void
  {
    $this->renderer->render($message);

    $logContext = ['emailType' => $emailType, 'userUuid' => $user->getUuid()];

    try {
      $sentMessage = $this->transport->send($message);
    } catch (TransportExceptionInterface $e) {
      $this->loggerService->error('Email not accepted', $logContext + ['reason' => $e->getMessage()]);

      throw $e;
    }

    $this->loggerService->info('Email accepted', $logContext + ['queueId' => $sentMessage?->getMessageId()]);
  }
}
