<?php

declare(strict_types=1);

use JR\Tracker\Enum\AppEnvironmentEnum;
use JR\Tracker\Enum\MailerDriverEnum;
use JR\Tracker\Enum\StorageDriverEnum;

$boolean = function (mixed $value) {
  if (in_array($value, ['true', 1, '1', true, 'yes', 'on'], true)) {
    return true;
  }

  return false;
};
$appEnv = $_ENV['APP_ENV'] ?? AppEnvironmentEnum::Production->value;

// Cookie/session names must stay pure ASCII (RFC 6265 token) - APP_NAME can contain
// diacritics (e.g. "Spotřeba energie"), which would otherwise land raw in the cookie
// name and get mangled differently across HTTP/2, proxies and PHP, breaking sessions.
$appNameAscii = strtr(mb_strtolower($_ENV['APP_NAME'], 'UTF-8'), [
  'á' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e', 'í' => 'i',
  'ň' => 'n', 'ó' => 'o', 'ř' => 'r', 'š' => 's', 'ť' => 't', 'ú' => 'u',
  'ů' => 'u', 'ý' => 'y', 'ž' => 'z',
]);
$appSnakeName = trim((string) preg_replace('/[^a-z0-9]+/', '_', $appNameAscii), '_');

$logFile = ($_ENV['LOG_FILE'] ?? '') ?: 'php://stderr';
if (!str_starts_with($logFile, '/') && !str_contains($logFile, '://')) {
  $logFile = dirname(__DIR__) . '/' . $logFile;
}


return [
  'app_key' => $_ENV['APP_KEY'] ?? '',
  'app_name' => $_ENV['APP_NAME'],
  'app_version' => $_ENV['APP_VERSION'] ?? '1.0',
  'app_url' => $_ENV['APP_URL'],
  'app_environment' => $appEnv,
  'display_error_details' => $boolean($_ENV['APP_DEBUG'] ?? 0),
  'log_errors' => true,
  'logger' => [
    'level' => strtolower($_ENV['LOG_LEVEL'] ?? 'info'),
    'format' => strtolower($_ENV['LOG_FORMAT'] ?? 'json'),
    'file' => $logFile,
  ],
  'client_app_url' => $_ENV['CLIENT_APP_URL'] ?? 'http://localhost:3005',
  'csrf_enabled' => $boolean($_ENV['CSRF_ENABLED'] ?? true),
  'verify_email_callback_url' => $_ENV['VERIFY_EMAIL_CALLBACK_URL'] ?? '',
  'password_reset_callback_url' => $_ENV['PASSWORD_RESET_CALLBACK_URL'] ?? '',
  'doctrine' => [
    'dev_mode' => AppEnvironmentEnum::isDevelopment($appEnv),
    // Warmed into the image at build time (cache:warmup) and read-only at runtime. Must stay outside STORAGE_PATH,
    // which is an emptyDir in k8s and would hide the warmed files.
    'metadata_cache_dir' => CACHE_PATH . '/doctrine/metadata',
    // DQL cannot be warmed ahead, so parsed queries are cached per pod in the writable temp dir.
    'query_cache_dir' => sys_get_temp_dir() . '/doctrine-query',
    'entity_dir' => [APP_PATH . '/Entity'],
    'connection' => [
      'driver' => $_ENV['DB_DRIVER'] ?? 'pdo_mysql',
      'host' => $_ENV['DB_HOST'] ?? 'localhost',
      'port' => $_ENV['DB_PORT'] ? (int) $_ENV['DB_PORT'] : 3306,
      'dbname' => $_ENV['DB_NAME'],
      'user' => $_ENV['DB_USER'],
      'password' => $_ENV['DB_PASS'],
      // Explicit version, so loading metadata (build-time warm-up) needs no DB connection. Keep it equal to the MySQL
      // image in consumption-gitops (apps/mysql) and update it with every MySQL upgrade.
      'serverVersion' => '8.4.13',
      'driverOptions' => [
        // Seconds, limits only connecting to a server that can't be reached. A frozen MySQL that still accepts
        // connections is ended only by request_terminate_timeout (docker/prod/fpm-ping.conf).
        \PDO::ATTR_TIMEOUT => 2,
      ],
    ],
  ],
  'token' => [
    'exp_access' => time() + $_ENV['TOKEN_EXP_ACCESS'] ?? 0,
    'exp_refresh' => time() + $_ENV['TOKEN_EXP_REFRESH'] ?? 0,
    'exp_refresh_session' => time() + $_ENV['TOKEN_EXP_REFRESH_SESSION'] ?? 0,
    'algorithm' => 'HS256',
    'key_access' => $_ENV['TOKEN_KEY_ACCESS'],
    'key_refresh' => $_ENV['TOKEN_KEY_REFRESH'],
  ],
  'admin_token' => [
    'exp_access' => time() + $_ENV['ADMIN_TOKEN_EXP_ACCESS'] ?? 0,
    'exp_refresh' => time() + $_ENV['ADMIN_TOKEN_EXP_REFRESH'] ?? 0,
    'exp_refresh_session' => time() + $_ENV['ADMIN_TOKEN_EXP_REFRESH_SESSION'] ?? 0,
    'algorithm' => 'HS256',
    'key_access' => $_ENV['ADMIN_TOKEN_KEY_ACCESS'],
    'key_refresh' => $_ENV['ADMIN_TOKEN_KEY_REFRESH'],
  ],
  'auth_cookie' => [
    'name' => $appSnakeName . '_refreshToken',
    'secure' => $boolean($_ENV['AUTH_COOKIE_SECURE'] ?? true),
    'http_only' => $boolean($_ENV['AUTH_COOKIE_HTTP_ONLY'] ?? true),
    'same_site' => $_ENV['AUTH_COOKIE_SAME_SITE'] ?? 'lax',
    'expires' => time() + $_ENV['TOKEN_EXP_REFRESH'] ?? 0,
    'path' => $_ENV['AUTH_COOKIE_PATH'] ?? '',
  ],

  'admin_auth_cookie' => [
    'name' => $appSnakeName . '_admin_refreshToken',
    'secure' => $boolean($_ENV['AUTH_COOKIE_SECURE'] ?? true),
    'http_only' => $boolean($_ENV['AUTH_COOKIE_HTTP_ONLY'] ?? true),
    'same_site' => $_ENV['AUTH_COOKIE_SAME_SITE'] ?? 'lax',
    'expires' => time() + $_ENV['ADMIN_TOKEN_EXP_REFRESH'] ?? 0,
    'path' => $_ENV['AUTH_ADMIN_COOKIE_PATH'] ?? '/admin',
  ],
  'session' => [
    'token_session_name' => $appSnakeName . '_token_session',
    'name' => $appSnakeName . '_session',
    'flash_name' => $appSnakeName . '_flash',
    'secure' => $boolean($_ENV['SESSION_SECURE'] ?? true),
    'httponly' => $boolean($_ENV['SESSION_HTTP_ONLY'] ?? true),
    'samesite' => $_ENV['SESSION_SAME_SITE'] ?? 'lax',
  ],
  'storage' => [
    'driver' => ($_ENV['STORAGE_DRIVER'] ?? '') === 's3' ? StorageDriverEnum::Remote_DO : StorageDriverEnum::Local,
    's3' => [
      'key' => $_ENV['S3_KEY'],
      'secret' => $_ENV['S3_SECRET'],
      'region' => $_ENV['S3_REGION'],
      'version' => $_ENV['S3_VERSION'],
      'endpoint' => $_ENV['S3_ENDPOINT'],
      'bucket' => $_ENV['S3_BUCKET'],
    ],
  ],
  'mailer' => [
    'driver' => MailerDriverEnum::from($_ENV['MAILER_DRIVER'] ?? MailerDriverEnum::SMTP->value),
    'dsn' => $_ENV['MAILER_DSN'],
    'from' => $_ENV['MAILER_FROM'],
  ],
  'redis' => [
    'host' => $_ENV['REDIS_HOST'],
    'port' => $_ENV['REDIS_PORT'],
    'password' => $_ENV['REDIS_PASSWORD'] ?? '',
    // Seconds to connect and to wait for an answer, so an unavailable Redis can't block all PHP workers
    'timeout' => 2,
  ],
  'trusted_proxies' => [],
  'limiter' => [
    'id' => 'default',
    'policy' => 'fixed_window',
    'interval' => '1 minute',
    'limit' => 15,
  ],
];
