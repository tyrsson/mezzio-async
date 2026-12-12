<?php

declare(strict_types=1);

namespace App;

/**
 * Stands in for the host application's provider, which is the class the package's
 * LoadBefore attribute names. The aggregator only orders against a provider that really
 * is that class, so a proof of ordering needs one.
 */
final class ConfigProvider
{
    /**
     * @return array<string, mixed>
     */
    public function __invoke(): array
    {
        return [
            'http-server' => [
                'workers' => 7,
            ],
        ];
    }
}
