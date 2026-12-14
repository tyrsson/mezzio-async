<?php

declare(strict_types=1);

namespace Bench\Http\Handler;

use Bench\Repository\ChirpRepository;
use Laminas\Diactoros\Response\JsonResponse;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * `GET /api/v1/chirps/{id}`.
 */
final readonly class ChirpDetailHandler implements RequestHandlerInterface
{
    public function __construct(
        private ChirpRepository $chirps,
    ) {}

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $chirp = $this->chirps->find((int) $request->getAttribute('id', 0));

        if (null === $chirp) {
            return new JsonResponse(data: ['message' => 'Not found'], status: 404);
        }

        return new JsonResponse(data: $chirp, headers: ['Vary' => 'Accept-Encoding']);
    }
}