<?php

declare(strict_types=1);

use Clockwork\Clockwork;
use Clockwork\Support\Slim\ClockworkMiddleware;
use JR\Tracker\Config;
use JR\Tracker\Enum\AppEnvironmentEnum;
use JR\Tracker\Middleware\ExposeCsrfTokenMiddleware;
use JR\Tracker\Middleware\SessionStartMiddleware;
use JR\Tracker\Middleware\ValidationExceptionMiddleware;
use JR\Tracker\Middleware\VerificationExceptionMiddleware;
use JR\Tracker\Service\Contract\LoggerServiceInterface;
use JR\Tracker\Shared\ErrorHandler\LoggingErrorHandler;
use Slim\App;

return function (App $app) {
  $container = $app->getContainer();
  $config = $container->get(Config::class);

  if ($config->get('csrf_enabled')) {
    $app->add('csrf');
    // Slim spousti naposledy pridany middleware jako prvni, takze tohle
    // zajisti, ze session bezi jeste pred CSRF Guardem (ten ji potrebuje
    // jako storage).
    $app->add(SessionStartMiddleware::class);
  }

  $app->add(VerificationExceptionMiddleware::class);
  $app->add(ValidationExceptionMiddleware::class);

  if (AppEnvironmentEnum::isDevelopment($config->get('app_environment'))) {
    $app->add(new ClockworkMiddleware($app, $container->get(Clockwork::class)));
  }

  $app->addBodyParsingMiddleware();

  if ($config->get('csrf_enabled')) {
    // Musi byt nejvic vnejsi vrstva (pridano tesne pred addErrorMiddleware),
    // aby obalilo i Validation/VerificationExceptionMiddleware - ty vyjimky
    // hlouběji v appce prevadi na Response, coz "prelétne" kolem cehokoliv
    // vnitrniho. ExposeCsrfTokenMiddleware proto cte token primo z Guard
    // instance (viz komentar v tom souboru), ne z $request atributu.
    $app->add(ExposeCsrfTokenMiddleware::class);
  }

  $errorMiddleware = $app->addErrorMiddleware(
    (bool) $config->get('display_error_details'),
    (bool) $config->get('log_errors'),
    true
  );
  $errorMiddleware->setDefaultErrorHandler(new LoggingErrorHandler(
    $app->getCallableResolver(),
    $app->getResponseFactory(),
    $container->get(LoggerServiceInterface::class)
  ));
};
