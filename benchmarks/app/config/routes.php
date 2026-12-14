<?php

declare(strict_types=1);

use Bench\Http\Handler\ChirpDetailHandler;
use Bench\Http\Handler\ChirpListHandler;
use Mezzio\Application;
use Mezzio\MiddlewareFactory;
use Psr\Container\ContainerInterface;

return static function (Application $app, MiddlewareFactory $factory, ContainerInterface $container): void {
    $app->get('/api/v1/chirps', ChirpListHandler::class, 'chirps.list');
    $app->get('/api/v1/chirps/{id:\d+}', ChirpDetailHandler::class, 'chirps.detail');
};