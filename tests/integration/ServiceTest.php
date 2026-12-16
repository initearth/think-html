<?php

declare(strict_types=1);

namespace Tests\integration;

use Initearth\ThinkHtml\contract\GeneratorInterface;
use Initearth\ThinkHtml\facade\Html;
use Initearth\ThinkHtml\Generator;
use Initearth\ThinkHtml\Service;
use PHPUnit\Framework\TestCase;
use think\App;

final class ServiceTest extends TestCase
{
    private App $app;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app = new App(dirname(__DIR__, 2));
        (new Service($this->app))->register();
    }

    public function testConfigDefaultsAreMerged(): void
    {
        self::assertSame('index', $this->app->config->get('think_html.default_template'));
        self::assertSame(['default'], $this->app->config->get('think_html.template_fallback'));
    }

    public function testContainerBindingsShareOneGenerator(): void
    {
        $generator = $this->app->make(Generator::class);

        self::assertInstanceOf(Generator::class, $generator);
        self::assertSame($generator, $this->app->make('think_html'));
        self::assertSame($generator, $this->app->make(GeneratorInterface::class));
    }

    public function testFacadeResolvesGenerator(): void
    {
        self::assertInstanceOf(Generator::class, Html::instance());
    }
}
