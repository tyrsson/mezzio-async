<?php

declare(strict_types=1);

use Bench\Http\Handler\ChirpDetailHandler;
use Bench\Http\Handler\ChirpListHandler;
use Bench\Repository\ChirpRepository;
use Laminas\ServiceManager\AbstractFactory\ReflectionBasedAbstractFactory;
use PhpDb\Adapter\AdapterInterface;
use PhpDb\Mysql\Pdo\Driver;

return [
    AdapterInterface::class => [
        'driver'     => Driver::class,
        'connection' => [
            'dbname'   => getenv('BENCH_DB_NAME') ?: 'bench',
            'host'     => getenv('BENCH_DB_HOST') ?: '127.0.0.1',
            'port'     => getenv('BENCH_DB_PORT') ?: '3306',
            'username' => getenv('BENCH_DB_USER') ?: 'bench',
            'password' => getenv('BENCH_DB_PASSWORD') ?: 'bench',
            'charset'  => 'utf8mb4',
            // One pooled connection per coroutine. Without pooling, concurrent requests share a
            // single PDO handle and interleaved unbuffered result sets fail.
            'driver_options' => defined('PDO::ATTR_POOL_ENABLED')
                ? [
                    PDO::ATTR_POOL_ENABLED              => true,
                    PDO::ATTR_POOL_MIN                  => 0,
                    PDO::ATTR_POOL_MAX                  => 20,
                    PDO::ATTR_POOL_HEALTHCHECK_INTERVAL => 30_000,
                ]
                : [],
        ],
    ],
    'dependencies' => [
        'factories' => [
            ChirpRepository::class     => ReflectionBasedAbstractFactory::class,
            ChirpListHandler::class    => ReflectionBasedAbstractFactory::class,
            ChirpDetailHandler::class  => ReflectionBasedAbstractFactory::class,
        ],
    ],
];