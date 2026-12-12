# Installation

## Requirements

- PHP 8.6+
- `ext-true_async`
- `ext-true_async_server`

The extension is not bundled with PHP. The `trueasync/php-true-async` image carries a build that has both, which is the
shortest path to a working environment.

Check a host before installing:

```bash
php -r 'foreach (["true_async", "true_async_server"] as $e) { echo $e, ": ", extension_loaded($e) ? "yes" : "no", PHP_EOL; }'
```

## Install the package

```bash
composer require webware/webware-async
```

## Register the provider

Add `Webware\Async\ConfigProvider` to `config/config.php`:

```php
$aggregator = new ConfigAggregator([
    // ... the framework providers
    Webware\Async\ConfigProvider::class,
    App\ConfigProvider::class,
]);
```

The provider carries `#[LoadBefore(App\ConfigProvider::class)]`, so the application provider loads after it and wins
wherever both set the same key.

The attribute is read by `Webware\ConfigManager\ConfigAggregator`. Under Laminas' aggregator it is inert, so list this
provider before `App\ConfigProvider` yourself.

That is the whole application change. `config/pipeline.php` and the route files stay as they are, and no application code is added.

`public/index.php` is not the server entry and does not need to change: the server is started from the command line, so that file keeps its FPM meaning and its console use.

## Prove it works

```bash
php vendor/bin/webware async:start
curl -i http://127.0.0.1:8080/
```

Ctrl+C stops the server. The request in flight is answered before the process exits.

## Optional: the console menu

The commands are registered under `Webware\Console\ConsoleInterface::class`, so they appear in the Webware console menu
with no further registration. The package does not require the console; installing it is what adds the menu:

```bash
composer require webware/webware-console
```
