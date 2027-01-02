<?php

declare(strict_types=1);

namespace Test\Unit\Mail;

use JR\Tracker\Entity\User\Contract\UserInterface;
use JR\Tracker\Service\Contract\LoggerServiceInterface;
use JR\Tracker\Service\Implementation\EmailService;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\BodyRendererInterface;

class EmailServiceTest extends TestCase
{
  private TransportInterface|MockObject $transport;
  private BodyRendererInterface|MockObject $renderer;
  private LoggerServiceInterface|MockObject $loggerService;
  private UserInterface|MockObject $user;
  private EmailService $emailService;

  protected function setUp(): void
  {
    $this->transport = $this->createMock(TransportInterface::class);
    $this->renderer = $this->createMock(BodyRendererInterface::class);
    $this->loggerService = $this->createMock(LoggerServiceInterface::class);

    $this->user = $this->createMock(UserInterface::class);
    $this->user->method('getUuid')->willReturn('uuid-user');

    $this->emailService = new EmailService(
      $this->transport,
      $this->renderer,
      $this->loggerService
    );
  }

  #[TestDox('EmailService: send renders and sends the email and logs its type, user UUID and queue ID')]
  public function testSendLogsAcceptedEmail(): void
  {
    $message = new TemplatedEmail();
    $sentMessage = $this->createMock(SentMessage::class);
    $sentMessage->method('getMessageId')->willReturn('4XyZ12abc');

    $this->renderer->expects($this->once())->method('render')->with($this->identicalTo($message));
    $this->transport->expects($this->once())
      ->method('send')
      ->with($this->identicalTo($message))
      ->willReturn($sentMessage);
    $this->loggerService->expects($this->never())->method('error');
    $this->loggerService->expects($this->once())
      ->method('info')
      ->with('Email accepted', ['emailType' => 'sign_up', 'userUuid' => 'uuid-user', 'queueId' => '4XyZ12abc']);

    $this->emailService->send($message, 'sign_up', $this->user);
  }

  #[TestDox('EmailService: send logs a refused email and throws the same exception again')]
  public function testSendLogsRefusedEmailAndRethrows(): void
  {
    $exception = new TransportException('Connection refused');

    $this->transport->expects($this->once())->method('send')->willThrowException($exception);
    $this->loggerService->expects($this->never())->method('info');
    $this->loggerService->expects($this->once())
      ->method('error')
      ->with('Email not accepted', [
        'emailType' => 'sign_up',
        'userUuid' => 'uuid-user',
        'reason' => 'Connection refused',
      ]);

    try {
      $this->emailService->send(new TemplatedEmail(), 'sign_up', $this->user);
      $this->fail('Expected TransportException was not thrown.');
    } catch (TransportException $e) {
      $this->assertSame($exception, $e);
    }
  }
}
