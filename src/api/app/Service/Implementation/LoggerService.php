<?php

declare(strict_types=1);

namespace JR\Tracker\Service\Implementation;

use JR\Tracker\Config;
use JR\Tracker\Service\Contract\LoggerServiceInterface;

class LoggerService implements LoggerServiceInterface
{
  private const array LEVELS = ['debug' => 0, 'info' => 1, 'warning' => 2, 'error' => 3];
  private const int JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;

  public function __construct(private readonly Config $config)
  {
  }

  public function error(string $message, array $context = []): void
  {
    $this->log('error', $message, $context);
  }

  public function warning(string $message, array $context = []): void
  {
    $this->log('warning', $message, $context);
  }

  public function info(string $message, array $context = []): void
  {
    $this->log('info', $message, $context);
  }

  public function debug(string $message, array $context = []): void
  {
    $this->log('debug', $message, $context);
  }

  #region Private methods
  private function log(string $level, string $message, array $context): void
  {
    $minLevel = self::LEVELS[$this->config->get('logger.level')] ?? self::LEVELS['info'];

    if (self::LEVELS[$level] < $minLevel) {
      return;
    }

    // Masked before encoding: in an encoded line the "n" of an escaped "\n" would be taken as a part of the email
    $message = $this->maskEmails($message);
    array_walk_recursive($context, function (mixed &$value): void {
      if (is_string($value)) {
        $value = $this->maskEmails($value);
      }
    });

    $time = (new \DateTimeImmutable())->format(\DateTimeInterface::RFC3339_EXTENDED);
    $ip = isset($_SERVER['REMOTE_ADDR']) ? ['ip' => $_SERVER['REMOTE_ADDR']] : [];

    $entry = $this->config->get('logger.format') === 'text'
      ? $this->formatText($time, $level, $message, $ip + $context)
      : json_encode(
        ['time' => $time, 'level' => $level, 'message' => $message] + $ip + ['context' => (object) $context],
        self::JSON_FLAGS
      );

    file_put_contents($this->config->get('logger.file'), $entry . PHP_EOL, FILE_APPEND);
  }

  private function formatText(string $time, string $level, string $message, array $context): string
  {
    $trace = isset($context['trace']) ? PHP_EOL . $context['trace'] : '';
    unset($context['trace']);

    $contextJson = $context ? ' ' . json_encode($context, self::JSON_FLAGS) : '';

    return "[{$time}] " . strtoupper($level) . ": {$message}{$contextJson}{$trace}";
  }

  private function maskEmails(string $value): string
  {
    return (string) preg_replace('/' . EMAIL_MASK_REGEX . '/', '[email]', $value);
  }
  #endregion
}
