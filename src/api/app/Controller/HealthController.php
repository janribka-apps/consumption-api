<?php

declare(strict_types=1);

namespace JR\Tracker\Controller;

use JR\Tracker\Enum\HttpStatusCode;
use JR\Tracker\Service\Contract\HealthServiceInterface;
use JR\Tracker\Shared\ResponseFormatter\ResponseFormatter;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class HealthController
{
  public function __construct(
    private readonly HealthServiceInterface $healthService,
    private readonly ResponseFormatter $responseFormatter,
  ) {
  }

  /**
   * Reports whether the API can reach everything it needs.
   *
   * The response never says which part failed, because the endpoint is public. The details are in the log.
   *
   * @param Request $request HTTP request
   * @param Response $response HTTP response
   * @return Response JSON response with 200 OK, or 503 Service Unavailable
   */
  public function check(Request $request, Response $response): Response
  {
    if (!$this->healthService->isHealthy()) {
      return $this->responseFormatter->asJson(
        $response->withStatus(HttpStatusCode::SERVICE_UNAVAILABLE->value),
        ['status' => 'unavailable']
      );
    }

    return $this->responseFormatter->asJson($response, ['status' => 'ok']);
  }
}
