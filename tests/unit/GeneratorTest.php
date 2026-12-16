<?php

declare(strict_types=1);

namespace Tests\unit;

use Initearth\ThinkHtml\exception\GenerateException;
use Initearth\ThinkHtml\Generator;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

final class GeneratorTest extends TestCase
{
    /** @var array<string, string> */
    private array $templates = [
        'index'  => '<title>{$title}</title><h1>{$name}</h1>{volist name="articles" id="a"}<span>{$a.title}</span>{/volist}',
        'list'   => '<title>{$page_title}</title>{volist name="articles" id="a"}<span>{$a.title}</span>{/volist}<nav>{$pagination.page}/{$pagination.pages}</nav>',
        'detail' => '<title>{$page_title}</title><div>{$content_html|raw}</div>',
        'default' => 'DEFAULT-TEMPLATE',
        'about'  => 'ABOUT-TEMPLATE',
        'charset' => '<meta charset="utf-8">OK',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->writeTemplates($this->templates);
    }

    public function testDefaultConfigFileExposesAllPublicKeys(): void
    {
        /** @var array<string, mixed> $config */
        $config = require dirname(__DIR__, 2) . '/src/config.php';

        self::assertSame([
            'template_path', 'output_path', 'default_template', 'template_rules',
            'template_fallback', 'view_suffix', 'cache_path', 'overwrite', 'suffix',
            'allowed_suffixes', 'charset', 'template_config', 'logger',
        ], array_keys($config));
    }

    public function testMakeWritesExpectedPathAndFlattensVariables(): void
    {
        $file = $this->generator($this->tempDir . '/template')->make([
            'site_id'      => '10001',
            'titleurl'     => '/article/123.html',
            'template'     => 'detail',
            'page_title'   => '文章标题',
            'content_html' => '<p>正文<b>加粗</b></p>',
        ]);

        self::assertSame($this->outputPath('10001/article/123.html'), $file);
        self::assertStringContainsString('<p>正文<b>加粗</b></p>', (string) file_get_contents($file));
    }

    public function testDirectoryTitleUrlWritesIndexHtml(): void
    {
        $file = $this->generator($this->tempDir . '/template')->make([
            'site_id'  => '10001',
            'titleurl'   => '/news/',
            'template'   => 'list',
            'page_title' => '新闻',
            'articles'   => [],
            'pagination' => ['page' => 1, 'pages' => 1, 'prev' => '', 'next' => ''],
        ]);

        self::assertSame($this->outputPath('10001/news/index.html'), $file);
    }

    public function testTitleUrlWithoutExtensionUsesConfiguredSuffix(): void
    {
        $file = $this->generator($this->tempDir . '/template')->make([
            'site_id'  => '10001',
            'titleurl' => '/about',
            'template' => 'about',
        ]);

        self::assertSame($this->outputPath('10001/about.html'), $file);
    }

    public function testHttpUrlUsesPathComponent(): void
    {
        $file = $this->generator($this->tempDir . '/template')->make([
            'site_id'  => '10001',
            'titleurl'   => 'https://example.com/news/?from=home#top',
            'template'   => 'list',
            'page_title' => '新闻',
            'articles'   => [],
            'pagination' => ['page' => 1, 'pages' => 1, 'prev' => '', 'next' => ''],
        ]);

        self::assertSame($this->outputPath('10001/news/index.html'), $file);
    }

    public function testFallsBackOnlyToDefaultTemplate(): void
    {
        $file = $this->generator($this->tempDir . '/template')->make([
            'site_id'  => '10002',
            'titleurl' => '/fallback.html',
            'template' => 'missing',
        ]);

        self::assertSame('DEFAULT-TEMPLATE', file_get_contents($file));
    }

    public function testStrictModeThrowsWhenTemplateMissing(): void
    {
        $generator = $this->generator($this->tempDir . '/template', ['template_fallback' => []]);

        $this->expectException(GenerateException::class);
        $generator->make([
            'site_id'  => '10003',
            'titleurl' => '/strict.html',
            'template' => 'missing',
        ]);
    }

    public function testConfiguredMissingPathThrows(): void
    {
        $generator = $this->generator($this->tempDir . '/not-found');

        $this->expectException(GenerateException::class);
        $this->expectExceptionMessage('No template found in configured path');
        $generator->make([
            'site_id'  => '10004',
            'titleurl' => '/missing.html',
        ]);
    }

    public function testOverwriteNeverKeepsExistingFile(): void
    {
        $target = $this->outputPath('10001/index.html');
        mkdir(dirname($target), 0755, true);
        file_put_contents($target, 'OLD');

        $this->generator($this->tempDir . '/template', ['overwrite' => 'never'])->make([
            'site_id'  => '10001',
            'titleurl' => 'index.html',
            'template' => 'index',
            'title'    => 'New',
            'name'     => 'New',
            'articles' => [],
        ]);

        self::assertSame('OLD', file_get_contents($target));
    }

    public function testOverwriteIfNewerRebuildsAfterTemplateChange(): void
    {
        $generator = $this->generator($this->tempDir . '/template', ['overwrite' => 'if_newer']);
        $data      = [
            'site_id'  => '10005',
            'titleurl' => '/incremental.html',
            'template' => 'index',
            'title'    => '标题',
            'name'     => '站点',
            'articles' => [],
        ];

        $generator->make($data);
        $target = $this->outputPath('10005/incremental.html');
        file_put_contents($target, 'OLD');
        $generator->make($data);
        self::assertSame('OLD', file_get_contents($target));

        touch($this->tempDir . '/template/index.html', time() + 10);
        $generator->make($data);
        self::assertStringContainsString('标题', (string) file_get_contents($target));
    }

    public function testAutoRulesSelectDetailTemplate(): void
    {
        $file = $this->generator($this->tempDir . '/template')->make([
            'site_id'        => '10006',
            'titleurl'       => '/auto.html',
            'article'        => ['id' => 1],
            'page_title'     => '自动详情',
            'content_html'   => '<p>内容</p>',
        ]);

        self::assertStringContainsString('<p>内容</p>', (string) file_get_contents($file));
    }

    public function testCustomAutoRulesAreSupported(): void
    {
        $generator = $this->generator($this->tempDir . '/template', [
            'template_rules' => ['featured' => 'detail'],
        ]);
        $file = $generator->make([
            'site_id'      => '10007',
            'titleurl'     => '/rule.html',
            'featured'     => true,
            'page_title'   => '规则详情',
            'content_html' => '<p>规则</p>',
        ]);

        self::assertStringContainsString('<p>规则</p>', (string) file_get_contents($file));
    }

    public function testSemanticInterfacesUseFixedDefaultsAndAllowOverride(): void
    {
        $generator = $this->generator($this->tempDir . '/template');

        $index = $generator->makeIndex([
            'site_id'  => '10008',
            'titleurl' => '/index.html',
            'article'  => ['id' => 1],
            'title'    => '首页接口',
            'name'     => '站点',
            'articles' => [],
        ]);
        self::assertStringContainsString('首页接口', (string) file_get_contents($index));

        $list = $generator->makeList([
            'site_id'    => '10009',
            'titleurl'   => '/list.html',
            'articles'   => [],
            'page_title' => '列表接口',
        ]);
        self::assertStringContainsString('1/1', (string) file_get_contents($list));

        $detail = $generator->makeDetail([
            'site_id'      => '10010',
            'titleurl'     => '/detail.html',
            'category'     => ['id' => 1],
            'page_title'   => '内容接口',
            'content_html' => '<p>正文</p>',
        ]);
        self::assertStringContainsString('<p>正文</p>', (string) file_get_contents($detail));

        $custom = $generator->makeCustom([
            'site_id'  => '10011',
            'titleurl' => '/custom.html',
            'template' => 'about',
        ]);
        self::assertSame('ABOUT-TEMPLATE', file_get_contents($custom));

        $override = $generator->makeIndex([
            'site_id'  => '10012',
            'titleurl' => '/override.html',
            'template' => 'about',
        ]);
        self::assertSame('ABOUT-TEMPLATE', file_get_contents($override));
    }

    public function testCustomPageRequiresTemplate(): void
    {
        $generator = $this->generator($this->tempDir . '/template');

        $this->expectException(GenerateException::class);
        $generator->makeCustom(['site_id' => '10013', 'titleurl' => '/custom.html']);
    }

    public function testInvalidSiteIdThrows(): void
    {
        $generator = $this->generator($this->tempDir . '/template');

        $this->expectException(GenerateException::class);
        $generator->make([
            'site_id'  => '../10014',
            'titleurl' => '/x.html',
            'template' => 'about',
        ]);
    }

    public function testExecutableExtensionThrows(): void
    {
        $generator = $this->generator($this->tempDir . '/template');

        $this->expectException(GenerateException::class);
        $generator->make([
            'site_id'  => '10015',
            'titleurl' => '/shell.php',
            'template' => 'about',
        ]);
    }

    public function testReservedFileNameThrows(): void
    {
        $generator = $this->generator($this->tempDir . '/template');

        $this->expectException(GenerateException::class);
        $generator->make([
            'site_id'  => '10016',
            'titleurl' => '/CON.html',
            'template' => 'about',
        ]);
    }

    public function testProtocolRelativeUrlThrows(): void
    {
        $generator = $this->generator($this->tempDir . '/template');

        $this->expectException(GenerateException::class);
        $generator->make([
            'site_id'  => '10017',
            'titleurl' => '//example.com/x',
            'template' => 'about',
        ]);
    }

    public function testTemplateTraversalThrows(): void
    {
        $generator = $this->generator($this->tempDir . '/template');

        $this->expectException(GenerateException::class);
        $generator->make([
            'site_id'  => '10018',
            'titleurl' => '/x.html',
            'template' => '../secret',
        ]);
    }

    public function testReservedDataKeyThrows(): void
    {
        $generator = $this->generator($this->tempDir . '/template');

        $this->expectException(GenerateException::class);
        $generator->make([
            'site_id'  => '10019',
            'titleurl' => '/x.html',
            'template' => 'about',
            'data'     => ['reserved' => true],
        ]);
    }

    public function testRenderExceptionKeepsBufferLevel(): void
    {
        $dir = $this->tempDir . '/bad';
        mkdir($dir, 0755, true);
        file_put_contents($dir . '/bad.html', '<?php throw new \RuntimeException("boom"); ?>');

        $generator = $this->generator($dir);
        $level     = ob_get_level();

        try {
            $generator->make([
                'site_id'  => '10020',
                'titleurl' => '/bad.html',
                'template' => 'bad',
            ]);
            self::fail('Expected GenerateException');
        } catch (GenerateException $e) {
            self::assertStringContainsString('Failed to render template', $e->getMessage());
            self::assertSame($level, ob_get_level());
        }
    }

    public function testNoTemporaryFilesRemain(): void
    {
        $this->generator($this->tempDir . '/template')->make([
            'site_id'  => '10021',
            'titleurl' => '/clean.html',
            'template' => 'about',
        ]);

        self::assertSame([], glob($this->tempDir . '/output/*.tmp') ?: []);
    }

    public function testCharsetConversionUpdatesMetaDeclaration(): void
    {
        if (!extension_loaded('mbstring')) {
            self::markTestSkipped('mbstring is required for charset conversion.');
        }

        $generator = $this->generator($this->tempDir . '/template', ['charset' => 'gb2312']);
        $file      = $generator->make([
            'site_id'  => '10022',
            'titleurl' => '/charset.html',
            'template' => 'charset',
        ]);

        self::assertStringContainsString('<meta charset="gb2312">', (string) file_get_contents($file));
    }

    public function testLoggerReceivesDebugEvent(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('debug');

        $this->generator($this->tempDir . '/template', ['logger' => $logger])->make([
            'site_id'  => '10023',
            'titleurl' => '/logged.html',
            'template' => 'about',
        ]);
    }
}
