<?php

declare(strict_types=1);

namespace Test\Unit\Logger;

use JR\Tracker\Config;
use JR\Tracker\Service\Implementation\LoggerService;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

class LoggerServiceTest extends TestCase
{
  private const string IP = '203.0.113.10';

  protected function setUp(): void
  {
    $_SERVER['REMOTE_ADDR'] = self::IP;
  }

  protected function tearDown(): void
  {
    unset($_SERVER['REMOTE_ADDR']);
  }

  #[TestDox('LoggerService: warning writes one JSON line with time, level, message, ip and nested context')]
  public function testWritesJsonEntry(): void
  {
    $output = $this->captureLog(
      'json',
      fn(LoggerService $logger) => $logger->warning('Login failed', [
        'userUuid' => null,
        'errors' => ['general' => ["bad\xFFbyte"]],
      ])
    );

    $this->assertSame(1, substr_count($output, PHP_EOL));
    $entry = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    $this->assertSame(['time', 'level', 'message', 'ip', 'context'], array_keys($entry));
    $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}[+-]\d\d:\d\d$/', $entry['time']);
    $this->assertSame('warning', $entry['level']);
    $this->assertSame('Login failed', $entry['message']);
    $this->assertSame(self::IP, $entry['ip']);
    // Invalid UTF-8 is substituted instead of losing the entry
    $this->assertSame(['userUuid' => null, 'errors' => ['general' => ["bad\u{FFFD}byte"]]], $entry['context']);
  }

  #[TestDox('LoggerService: error in the text format prints the trace on its own lines below the entry')]
  public function testWritesTextEntryWithTrace(): void
  {
    $output = $this->captureLog(
      'text',
      fn(LoggerService $logger) => $logger->error('Boom', ['line' => 12, 'trace' => "#0 a.php(1)\n#1 {main}"])
    );

    $lines = explode(PHP_EOL, $output);
    $this->assertStringEndsWith('] ERROR: Boom {"ip":"' . self::IP . '","line":12}', $lines[0]);
    $this->assertSame(['#0 a.php(1)', '#1 {main}', ''], array_slice($lines, 1));
  }

  #[TestDox('LoggerService: an entry below the configured level is skipped')]
  public function testSkipsEntryBelowLevel(): void
  {
    $output = $this->captureLog('json', function (LoggerService $logger): void {
      $logger->info('skipped');
      $logger->warning('written');
    }, 'warning');

    $this->assertStringNotContainsString('skipped', $output);
    $this->assertStringContainsString('written', $output);
  }

  #[TestDox('LoggerService: emails are masked in the message and the nested context and the JSON stays valid')]
  public function testMasksEmails(): void
  {
    $output = $this->captureLog('json', fn(LoggerService $logger) => $logger->error(
      "Duplicate entry 'jan.novak+test@example.com' for key",
      ['path' => '/user/jan%40example.com', 'previous' => [['message' => "First line\nuser@example.co.uk."]]]
    ));

    $entry = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    $this->assertSame("Duplicate entry '[email]' for key", $entry['message']);
    $this->assertSame(
      ['path' => '/user/[email]', 'previous' => [['message' => "First line\n[email]."]]],
      $entry['context']
    );
  }

  private function captureLog(string $format, callable $write, string $level = 'info'): string
  {
    $config = $this->createMock(Config::class);
    $config->method('get')
      ->willReturnCallback(fn(string $name) => [
        'logger.level' => $level,
        'logger.format' => $format,
        'logger.file' => 'php://output',
      ][$name]);

    ob_start();

    try {
      $write(new LoggerService($config));
    } finally {
      $output = (string) ob_get_clean();
    }

    return $output;
  }
}
