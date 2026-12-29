<?php

declare(strict_types=1);

use JR\Tracker\Controller\HealthController;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

return function (App $app) {
  $app->group('/api', function (RouteCollectorProxy $api) {
    getWebRoutes($api);
    getAdminRoutes($api);

    // No RateLimitMiddleware: it needs Redis itself, so a Redis outage would end as 500 instead of 503
    $api->get('/health', [HealthController::class, 'check']);
  });

  // TODO: Na endpointy, ktere se volaji jenom kdy6 jsem prihlaseny pridat VerifyEmailMidlleware a upravit authMiddleware a napojit asi na stejne endpointy
  // TODO: Pridat ValidationSignatureMiddlewrae podle expennies
};
