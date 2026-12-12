<?php

declare(strict_types=1);

namespace WebwareTestIntegration\Async\Config;

use App\ConfigProvider as AppConfigProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webware\Async\ConfigProvider;
use Webware\ConfigManager\ConfigAggregator;

/**
 * The package's LoadBefore declaration is only worth carrying if the aggregator the
 * application actually uses honours it. This aggregates through ConfigManager, the
 * aggregator that reads the attribute, and supplies the application provider first to
 * prove the ordering moved it.
 */
#[CoversClass(ConfigProvider::class)]
final class ProviderOrderingTest extends TestCase
{
    #[Test]
    public function theApplicationProviderWinsEvenWhenItIsSuppliedFirst(): void
    {
        $aggregator = new ConfigAggregator([
            AppConfigProvider::class,
            ConfigProvider::class,
        ]);

        $config = $aggregator->toArray();

        static::assertSame(
            7,
            $config[ConfigProvider::HTTP_SERVER][ConfigProvider::WORKERS],
            'The application provider must load after this one, so its value wins.',
        );
        static::assertSame(
            30,
            $config[ConfigProvider::HTTP_SERVER][ConfigProvider::KEEP_ALIVE_TIMEOUT],
            'This package still contributes every default the application leaves alone.',
        );
    }
}
