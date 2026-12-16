<?php
declare(strict_types=1);

namespace Initearth\ThinkHtml;

use think\Service as ThinkService;

/**
 * ThinkPHP 8 服务注册
 *
 * composer.json 中通过 extra.think.services 自动加载，
 * 负责合并配置并绑定生成器实例与容器别名。
 */
class Service extends ThinkService
{
    public function register(): void
    {
        $default = require dirname(__DIR__) . '/config/think_html.php';
        $current = (array) $this->app->config->get('think_html', []);

        foreach (array_merge($default, $current) as $key => $value) {
            $this->app->config->set('think_html.' . $key, $value);
        }

        $instance = null;
        $factory  = function ($app) use (&$instance) {
            return $instance ??= new Generator((array) $app->config->get('think_html', []));
        };

        $this->app->bind('think_html', $factory);
        $this->app->bind(Generator::class, $factory);
    }

    public function boot(): void
    {
    }
}