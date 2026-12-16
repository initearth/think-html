<?php

declare(strict_types=1);

namespace Initearth\ThinkHtml;

use Initearth\ThinkHtml\contract\GeneratorInterface;
use think\Service as ThinkService;

/**
 * ThinkPHP 8.1 service registration.
 *
 * Merges package defaults, binds one shared Generator instance to the
 * container, and leaves all behaviour opt-in for the host application.
 */
final class Service extends ThinkService
{
    public function register(): void
    {
        /** @var array<string, mixed> $default */
        $default = require __DIR__ . '/config.php';

        /** @var array<string, mixed> $current */
        $current = (array) $this->app->config->get('think_html', []);

        $this->app->config->set(array_merge($default, $current), 'think_html');

        $app      = $this->app;
        $instance = null;
        $factory  = function () use ($app, &$instance): Generator {
            /** @var array<string, mixed> $config */
            $config = $app->config->get('think_html', []);

            return $instance ??= new Generator($config);
        };

        $this->app->bind('think_html', $factory);
        $this->app->bind(Generator::class, $factory);
        $this->app->bind(GeneratorInterface::class, $factory);
    }

    public function boot(): void
    {
    }
}
