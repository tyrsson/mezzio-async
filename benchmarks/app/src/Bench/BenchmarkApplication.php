<?php

declare(strict_types=1);

/*
 * This file is part of the webware/webware-async benchmarks.
 *
 * Copyright (c) 2025-2026 Joey Smith <jsmith@webinertia.net>
 * and contributors.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Bench;

use Laminas\ConfigAggregator\ArrayProvider;
use Laminas\ConfigAggregator\ConfigAggregator;
use Laminas\Diactoros\ConfigProvider as DiactorosConfigProvider;
use Laminas\ServiceManager\ServiceManager;
use Mezzio\ConfigProvider as MezzioConfigProvider;
use Mezzio\Router\ConfigProvider as RouterConfigProvider;
use Mezzio\Router\FastRouteRouter\ConfigProvider as FastRouteConfigProvider;
use PhpDb\ConfigProvider as PhpDbConfigProvider;
use PhpDb\Mysql\ConfigProvider as MysqlConfigProvider;
use Webware\Async\ConfigProvider as AsyncConfigProvider;
use Webware\Console\ConfigProvider as ConsoleConfigProvider;

/**
 * The benchmark application, built the way a consumer builds one: a config aggregator, then a
 * service manager. Small on purpose, because the scenario measures the server and not the app.
 */
final readonly class BenchmarkApplication
{
    public static function container(): ServiceManager
    {
        $config = new ConfigAggregator([
            DiactorosConfigProvider::class,
            MezzioConfigProvider::class,
            RouterConfigProvider::class,
            FastRouteConfigProvider::class,
            PhpDbConfigProvider::class,
            MysqlConfigProvider::class,
            AsyncConfigProvider::class,
            ConsoleConfigProvider::class,
            new ArrayProvider(require __DIR__ . '/../../config/dependencies.php'),
            new ArrayProvider(require __DIR__ . '/../../config/http-server.php'),
        ]);

        /** @var array{dependencies: array<string, mixed>} $merged */
        $merged = $config->getMergedConfig();

        // Mezzio's skeleton exposes the merged configuration as a service named `config`, and
        // PhpDb's adapter factory asks for it by that name.
        $dependencies                    = $merged['dependencies'];
        $dependencies['services']        = ['config' => $merged];

        return new ServiceManager($dependencies);
    }
}