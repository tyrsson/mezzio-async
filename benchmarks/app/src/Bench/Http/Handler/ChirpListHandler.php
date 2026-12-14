<?php

declare(strict_types=1);

namespace Bench\Http\Handler;

use Bench\Repository\ChirpRepository;
use Laminas\Diactoros\Response\JsonResponse;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function ceil;
use function max;
use function min;

/**
 * `GET /api/v1/chirps`, answering with Laravel's paginator envelope so the load generator's own
 * response checks apply unchanged.
 */
final readonly class ChirpListHandler implements RequestHandlerInterface
{
    private const int PER_PAGE = 50;

    public function __construct(
        private ChirpRepository $chirps,
    ) {}

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $params = $request->getQueryParams();
        $total  = $this->chirps->count();
        $last   = max(1, (int) ceil($total / self::PER_PAGE));
        $page   = min(max(1, (int) ($params['page'] ?? 1)), $last);

        return new JsonResponse(
            data   : [
                'data'          => $this->chirps->page(self::PER_PAGE, ($page - 1) * self::PER_PAGE),
                'current_page'  => $page,
                'per_page'      => self::PER_PAGE,
                'total'         => $total,
                'last_page'     => $last,
                'next_page_url' => $page < $last ? '/api/v1/chirps?page=' . ($page + 1) : null,
                'prev_page_url' => $page > 1 ? '/api/v1/chirps?page=' . ($page - 1) : null,
            ],
            headers: ['Vary' => 'Accept-Encoding'],
        );
    }
}