<?php

declare(strict_types=1);

use Webware\Async\ConfigProvider;

return [
    ConfigProvider::HTTP_SERVER => [
        ConfigProvider::WORKERS     => 1,
        ConfigProvider::PID_FILE    => 'data/bench.pid',
        // The load generator's own response checks require a gzip body, and JSON is not in the
        // extension's default MIME list.
        ConfigProvider::COMPRESSION => [
            'enabled'    => true,
            // The detail response is about 110 bytes, and the load generator requires gzip on it.\n            // Cloudflare compressed small responses in the original run; so does this.\n            'min_size'   => 512,
            'mime_types' => ['application/json'],
        ],
    ],
];