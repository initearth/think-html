<?php

declare(strict_types=1);

namespace Tests;

use Initearth\ThinkHtml\Generator;
use PHPUnit\Framework\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . '/think_html_' . bin2hex(random_bytes(6));
        mkdir($this->tempDir . '/template', 0755, true);
        mkdir($this->tempDir . '/output', 0755, true);
        mkdir($this->tempDir . '/cache', 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);

        parent::tearDown();
    }

    /**
     * @param array<string, string> $templates
     */
    protected function writeTemplates(array $templates, ?string $dir = null): string
    {
        $dir ??= $this->tempDir . '/template';

        foreach ($templates as $name => $content) {
            file_put_contents($dir . '/' . $name . '.html', $content);
        }

        return $dir;
    }

    /**
     * @param array<string, mixed> $config
     */
    protected function generator(string $templateDir, array $config = []): Generator
    {
        return new Generator(array_merge([
            'template_path' => $templateDir,
            'output_path'   => $this->tempDir . '/output',
            'cache_path'    => $this->tempDir . '/cache',
        ], $config));
    }

    protected function outputPath(string $relative): string
    {
        return str_replace('\\', '/', $this->tempDir . '/output/' . $relative);
    }

    protected function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($directory);
    }
}
