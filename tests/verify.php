<?php
declare(strict_types=1);

use Initearth\ThinkHtml\Exception\GenerateException;
use Initearth\ThinkHtml\Generator;

$root = dirname(__DIR__);

// 不依赖 vendor 中可能过期的 composer 自动加载元数据
spl_autoload_register(function (string $class) use ($root): void {
    $prefix = 'Initearth\\ThinkHtml\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $file = $root . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

require $root . '/vendor/autoload.php';

$output       = $root . '/tests/build';
$cache        = sys_get_temp_dir() . '/think_html-test';
$tplRoot      = sys_get_temp_dir() . '/think_html-templates';
$fallbackDir  = sys_get_temp_dir() . '/think_html-fallback';
$strictDir    = sys_get_temp_dir() . '/think_html-strict';
$defaultDir   = $root . '/template';

$templates = [
    'index' => <<<'HTML'
<title>{$title}</title>
<h1>{$name}</h1>
<ul class="nav">
{volist name="categories" id="c"}
    <li><a href="{$c.url}">{$c.name}</a></li>
{/volist}
</ul>
<ul class="articles">
{volist name="articles" id="a"}
    <li><a href="{$a.url}">{$a.title}</a></li>
{/volist}
</ul>
HTML,
    'list' => <<<'HTML'
<title>{$page_title}</title>
<h1>{$name}</h1>
<ul class="articles">
{volist name="articles" id="a"}
    <li><a href="{$a.url}">{$a.title}</a></li>
{/volist}
</ul>
{if condition="$pagination.pages > 1"}
<div class="pagination">
    {if condition="$pagination.prev != ''"}<a href="{$pagination.prev}">上一页</a>{/if}
    <a href="{$pagination.next}">下一页</a>
</div>
{/if}
HTML,
    'detail' => <<<'HTML'
<title>{$page_title}</title>
<h1>{$title}</h1>
<div class="meta">{$author} {$published_text}</div>
<div class="content">{$content_html|raw}</div>
HTML,
];

removeDirectory($output);
removeDirectory($tplRoot);
removeDirectory($fallbackDir);
removeDirectory($strictDir);

if (is_dir($cache)) {
    removeDirectory($cache);
}

foreach ([$tplRoot, $fallbackDir, $strictDir] as $dir) {
    if (!mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('无法创建测试模板目录：' . $dir);
    }
}

foreach ($templates as $name => $content) {
    file_put_contents($tplRoot . '/' . $name . '.html', $content);
}

// index 与 default 共存，用于验证回退不会错误地选中 index
file_put_contents($fallbackDir . '/index.html', 'INDEX-FALLBACK');
file_put_contents($fallbackDir . '/default.html', 'DEFAULT-FALLBACK');

// 严格模式用的模板目录：只有 default.html，没有 detail.html
file_put_contents($strictDir . '/default.html', 'STRICT-DEFAULT');

$generator = new Generator([
    'template_path' => $tplRoot,
    'output_path'   => $output,
    'cache_path'    => $cache,
    'debug'         => true,
]);

$home = [
    'name'        => '示例站点',
    'title'       => '示例站点 - 首页',
    'keywords'    => '静态站点,ThinkPHP',
    'description' => '使用 think_html 生成的静态站点',
];

$categoryFields = [
    'name'             => '新闻中心',
    'title'            => '新闻中心',
    'page_title'       => '新闻中心',
    'page_keywords'    => '新闻,资讯',
    'page_description' => '新闻中心列表',
];

$articleFields = [
    'title'            => '文章标题',
    'page_title'       => '文章标题',
    'page_keywords'    => '关键词',
    'page_description' => '文章摘要',
    'author'           => '作者',
    'published_text'   => '2026-11-07',
    'content_html'     => '<p>正文<b>加粗</b></p>',
];

$categories = [
    ['name' => '新闻中心', 'url' => '/news/'],
    ['name' => '产品中心', 'url' => '/product/'],
];

$articles = [
    ['title' => '第一篇文章', 'url' => '/article/1.html', 'published_text' => '2026-11-07'],
    ['title' => '第二篇文章', 'url' => '/article/2.html', 'published_text' => '2026-11-06'],
];

$cases = [
    [
        'name'     => '首页（site_id 作为根目录）',
        'expected' => '10001/index.html',
        'data'     => array_merge($home, [
            'site_id'    => '10001',
            'titleurl'   => 'index.html',
            'template'   => 'index',
            'categories' => $categories,
            'articles'   => $articles,
        ]),
    ],
    [
        'name'     => '列表页（显式 template）',
        'expected' => '10001/news/index.html',
        'data'     => array_merge($categoryFields, [
            'site_id'    => '10001',
            'titleurl'   => '/news/',
            'template'   => 'list',
            'articles'   => $articles,
            'pagination' => ['page' => 1, 'pages' => 3, 'prev' => '', 'next' => '/news/2.html'],
        ]),
    ],
    [
        'name'     => '详情页（显式 template）',
        'expected' => '10002/article/123.html',
        'data'     => array_merge($articleFields, [
            'site_id'  => '10002',
            'titleurl' => '/article/123.html',
            'template' => 'detail',
        ]),
    ],
    [
        'name'     => '未指定 template 使用默认模板',
        'expected' => '10002/auto/1.html',
        'data'     => array_merge($home, [
            'site_id'    => '10002',
            'titleurl'   => '/auto/1.html',
            'categories' => [],
            'articles'   => [],
        ]),
    ],
    [
        'name'     => 'titleurl 无扩展名自动补全',
        'expected' => '10001/about.html',
        'data'     => array_merge($home, [
            'site_id'    => '10001',
            'titleurl'   => '/about',
            'template'   => 'index',
            'categories' => $categories,
            'articles'   => $articles,
        ]),
    ],
    [
        'name'     => 'site_id 目录隔离',
        'expected' => '10003/index.html',
        'data'     => array_merge($home, [
            'site_id'    => '10003',
            'titleurl'   => 'index.html',
            'template'   => 'index',
            'categories' => $categories,
            'articles'   => $articles,
        ]),
    ],
    [
        'name'     => 'HTTP URL 取路径部分',
        'expected' => '10007/news/index.html',
        'data'     => array_merge($home, [
            'site_id'    => '10007',
            'titleurl'   => 'https://example.com/news/?from=home',
            'template'   => 'index',
            'categories' => [],
            'articles'   => [],
        ]),
    ],
];

$passed = 0;
$failed = 0;

foreach ($cases as $case) {
    [$file, $relative] = makeFile($generator, $case['data']);

    check(
        $case['name'] . ' 输出路径',
        $relative === $case['expected'],
        sprintf('期望 %s，实际 %s', $case['expected'], $relative),
        $passed,
        $failed
    );

    check(
        $case['name'] . ' 文件存在',
        is_file($file),
        '文件不存在：' . $file,
        $passed,
        $failed
    );
}

$content = (string) file_get_contents($output . '/10001/index.html');
check('模板使用扁平字段', str_contains($content, '示例站点 - 首页'), '未找到标题', $passed, $failed);
check('首页渲染分类', str_contains($content, '新闻中心'), '未找到分类', $passed, $failed);
check('首页渲染文章列表', str_contains($content, '第一篇文章'), '未找到文章', $passed, $failed);

$detail = (string) file_get_contents($output . '/10002/article/123.html');
check('详情页渲染扁平字段', str_contains($detail, '文章标题'), '未找到文章标题', $passed, $failed);
check('详情页正文未被转义', str_contains($detail, '<p>正文<b>加粗</b></p>'), '正文 HTML 被转义', $passed, $failed);

$list = (string) file_get_contents($output . '/10001/news/index.html');
check('列表页渲染分页', str_contains($list, '/news/2.html'), '未找到分页链接', $passed, $failed);

// 找不到指定模板时只回退 default.html，不回退 index.html
$fallback = new Generator([
    'template_path' => $fallbackDir,
    'output_path'   => $output,
    'cache_path'    => $cache,
]);
$fallbackFile = $fallback->make(array_merge($articleFields, [
    'site_id'  => '10004',
    'titleurl' => '/fallback/page.html',
    'template' => 'detail',
]));
check(
    '模板缺失只回退 default.html',
    str_contains((string) file_get_contents($fallbackFile), 'DEFAULT-FALLBACK')
    && !str_contains((string) file_get_contents($fallbackFile), 'INDEX-FALLBACK'),
    '回退到了 index.html 或未回退 default.html',
    $passed,
    $failed
);

// 严格模式：模板缺失直接抛出异常
$strict = new Generator([
    'template_path'     => $strictDir,
    'output_path'       => $output,
    'cache_path'        => $cache,
    'template_fallback' => [],
]);
expectException(
    '严格模式模板缺失抛异常',
    static fn () => $strict->make(array_merge($articleFields, [
        'site_id'  => '10008',
        'titleurl' => '/strict.html',
        'template' => 'detail',
    ])),
    GenerateException::class,
    'detail',
    $passed,
    $failed
);

// 显式配置路径失效时不允许静默回落到包内模板
$missing = new Generator([
    'template_path' => $tplRoot . '/not-exists',
    'output_path'   => $output,
    'cache_path'    => $cache,
]);
expectException(
    '配置模板路径不存在时抛异常',
    static fn () => $missing->make(array_merge($articleFields, [
        'site_id'  => '10009',
        'titleurl' => '/missing.html',
    ])),
    GenerateException::class,
    '配置的模板路径',
    $passed,
    $failed
);

// 配置为模板文件时直接使用
$fileGenerator = new Generator([
    'template_path' => $tplRoot . '/index.html',
    'output_path'   => $output,
    'cache_path'    => $cache,
]);
$fileOut = $fileGenerator->make(array_merge($home, [
    'site_id'    => '10005',
    'titleurl'   => '/file.html',
    'categories' => $categories,
    'articles'   => $articles,
]));
check(
    '配置模板文件直接渲染',
    is_file($fileOut) && str_contains((string) file_get_contents($fileOut), '示例站点'),
    '未使用指定模板文件',
    $passed,
    $failed
);

// 覆盖开关：overwrite=false 时保留原内容
$guard = new Generator([
    'template_path' => $tplRoot,
    'output_path'   => $output,
    'cache_path'    => $cache,
    'overwrite'     => false,
]);
$guard->make(array_merge($home, [
    'site_id'    => '10001',
    'titleurl'   => 'index.html',
    'template'   => 'index',
    'categories' => [],
    'articles'   => [],
]));
$guardContent = (string) file_get_contents($output . '/10001/index.html');
check('覆盖开关生效', str_contains($guardContent, '第一篇文章'), 'overwrite=false 时文件被覆盖', $passed, $failed);

// overwrite=if_newer：模板未变更时跳过，模板更新后重新生成
$incremental = new Generator([
    'template_path' => $tplRoot,
    'output_path'   => $output,
    'cache_path'    => $cache,
    'overwrite'     => 'if_newer',
]);
$incrementalPage = array_merge($home, [
    'site_id'    => '10010',
    'titleurl'   => '/incremental.html',
    'template'   => 'index',
    'categories' => [],
    'articles'   => [],
]);
$incremental->make($incrementalPage);
file_put_contents($output . '/10010/incremental.html', 'OLD');
check(
    'if_newer 跳过未更新模板',
    (string) file_get_contents($output . '/10010/incremental.html') === 'OLD',
    '目标文件被意外覆盖',
    $passed,
    $failed
);
touch($tplRoot . '/index.html', time() + 10);
$incremental->make($incrementalPage);
check(
    'if_newer 在模板更新后重写',
    str_contains((string) file_get_contents($output . '/10010/incremental.html'), '示例站点'),
    '模板更新后未重新生成',
    $passed,
    $failed
);
touch($tplRoot . '/index.html', time());

// 自定义自动识别规则
$ruleGenerator = new Generator([
    'template_path'  => $tplRoot,
    'output_path'    => $output,
    'cache_path'     => $cache,
    'template_rules' => ['featured' => 'detail'],
]);
$ruleFile = $ruleGenerator->make(array_merge($articleFields, [
    'site_id'   => '10011',
    'titleurl'  => '/rule.html',
    'featured'  => true,
]));
check(
    '自定义模板识别规则',
    str_contains((string) file_get_contents($ruleFile), '作者'),
    '未按 template_rules 选择 detail 模板',
    $passed,
    $failed
);

// 输入安全
$safeData = array_merge($home, [
    'site_id'    => '10012',
    'titleurl'   => '/safe.html',
    'template'   => 'index',
    'categories' => [],
    'articles'   => [],
]);

expectException(
    '非法 site_id 抛异常',
    static fn () => $generator->make(array_merge($safeData, ['site_id' => '../10012'])),
    GenerateException::class,
    'site_id',
    $passed,
    $failed
);
expectException(
    '可执行扩展名被拒绝',
    static fn () => $generator->make(array_merge($safeData, ['titleurl' => '/shell.php'])),
    GenerateException::class,
    '扩展名',
    $passed,
    $failed
);
expectException(
    '系统保留文件名被拒绝',
    static fn () => $generator->make(array_merge($safeData, ['titleurl' => '/CON.html'])),
    GenerateException::class,
    '保留名称',
    $passed,
    $failed
);
expectException(
    '模板名穿越被拒绝',
    static fn () => $generator->make(array_merge($safeData, ['template' => '../secret'])),
    GenerateException::class,
    '模板名称',
    $passed,
    $failed
);
expectException(
    '协议相对 URL 被拒绝',
    static fn () => $generator->make(array_merge($safeData, ['titleurl' => '//example.com/x'])),
    GenerateException::class,
    '协议相对',
    $passed,
    $failed
);
expectException(
    '保留字段 data 被拒绝',
    static fn () => $generator->make(array_merge($safeData, ['data' => ['x' => 1]])),
    GenerateException::class,
    '保留字段',
    $passed,
    $failed
);

// 渲染异常后输出缓冲层级保持不变
$badTplDir = sys_get_temp_dir() . '/think_html-bad-tpl';
removeDirectory($badTplDir);
mkdir($badTplDir, 0755, true);
file_put_contents($badTplDir . '/bad.html', '<?php throw new RuntimeException("boom"); ?>');
$bad = new Generator([
    'template_path' => $badTplDir,
    'output_path'   => $output,
    'cache_path'    => $cache,
]);
$level = ob_get_level();
expectException(
    '渲染异常转换为 GenerateException',
    static fn () => $bad->make(array_merge($safeData, ['template' => 'bad'])),
    GenerateException::class,
    '渲染模板',
    $passed,
    $failed
);
check('渲染异常后输出缓冲层级不变', ob_get_level() === $level, '输出缓冲泄漏', $passed, $failed);

// 原子写不遗留临时文件
$tempFiles = glob($output . '/*.tmp') ?: [];
check('无临时文件残留', $tempFiles === [], '存在临时文件：' . implode(',', $tempFiles), $passed, $failed);

// 配置文件暴露所有对外配置项
$packageConfig = require $root . '/config/think_html.php';
$requiredKeys  = [
    'template_path', 'output_path', 'default_template', 'template_rules', 'template_fallback',
    'view_suffix', 'cache_path', 'overwrite', 'suffix', 'allowed_suffixes',
    'charset', 'template_config', 'debug',
];
check(
    '配置文件包含全部对外配置项',
    array_keys($packageConfig) === $requiredKeys,
    '配置项不一致：' . implode(',', array_keys($packageConfig)),
    $passed,
    $failed
);

// 未配置模板路径且项目目录无模板时回退包内 template
$currentDir = (string) getcwd();
$autoFile   = null;

try {
    chdir(sys_get_temp_dir());

    $auto     = new Generator([
        'output_path' => $output,
        'cache_path'  => $cache,
    ]);
    $autoFile = $auto->make(array_merge($articleFields, [
        'site_id'  => '10006',
        'titleurl' => '/auto/package.html',
        'template' => 'detail',
    ]));
} finally {
    chdir($currentDir);
}

check(
    '找不到模板时使用包内模板',
    $autoFile !== null
    && is_file($autoFile)
    && str_contains((string) file_get_contents($autoFile), '默认模板'),
    '未回退到包内 template',
    $passed,
    $failed
);

// 四类语义接口
$apiDir = sys_get_temp_dir() . '/think_html-api';
removeDirectory($apiDir);
mkdir($apiDir, 0755, true);
file_put_contents($apiDir . '/index.html', 'API-INDEX');
file_put_contents($apiDir . '/list.html', 'API-LIST-{$pagination.page}/{$pagination.pages}');
file_put_contents($apiDir . '/detail.html', 'API-DETAIL');
file_put_contents($apiDir . '/custom.html', 'API-CUSTOM');

$api  = new Generator([
    'template_path' => $apiDir,
    'output_path'   => $output,
    'cache_path'    => $cache,
]);
$base = ['site_id' => '10020', 'titleurl' => '/api.html'];

$indexFile = $api->makeIndex(array_merge($base, ['article' => '干扰字段']));
check(
    'makeIndex 固定使用 index 模板',
    str_contains((string) file_get_contents($indexFile), 'API-INDEX'),
    '未使用 index 模板',
    $passed,
    $failed
);

$listFile = $api->makeList($base);
check(
    'makeList 固定使用 list 模板并补全分页',
    str_contains((string) file_get_contents($listFile), 'API-LIST-1/1'),
    '未使用 list 模板或分页默认值缺失',
    $passed,
    $failed
);

$detailFile = $api->makeDetail(array_merge($base, ['category' => '干扰字段']));
check(
    'makeDetail 固定使用 detail 模板',
    str_contains((string) file_get_contents($detailFile), 'API-DETAIL'),
    '未使用 detail 模板',
    $passed,
    $failed
);

$customFile = $api->makeCustom(array_merge($base, ['template' => 'custom']));
check(
    'makeCustom 使用指定模板',
    str_contains((string) file_get_contents($customFile), 'API-CUSTOM'),
    '未使用自定义模板',
    $passed,
    $failed
);

expectException(
    'makeCustom 缺少 template 抛异常',
    static fn () => $api->makeCustom($base),
    GenerateException::class,
    'template',
    $passed,
    $failed
);

$overrideFile = $api->makeIndex(array_merge($base, ['template' => 'custom']));
check(
    '语义接口允许显式覆盖模板',
    str_contains((string) file_get_contents($overrideFile), 'API-CUSTOM'),
    '显式 template 未生效',
    $passed,
    $failed
);

echo PHP_EOL . sprintf('通过 %d 项，失败 %d 项', $passed, $failed) . PHP_EOL;
exit($failed > 0 ? 1 : 0);

/**
 * @return array{0: string, 1: string}
 */
function makeFile(Generator $generator, array $data): array
{
    $file     = $generator->make($data);
    $relative = str_replace('\\', '/', substr($file, strlen(str_replace('\\', '/', (string) $GLOBALS['output'])) + 1));

    return [$file, $relative];
}

function check(string $name, bool $condition, string $message, int &$passed, int &$failed): void
{
    if ($condition) {
        $passed++;
        echo '[通过] ' . $name . PHP_EOL;

        return;
    }

    $failed++;
    echo '[失败] ' . $name . '：' . $message . PHP_EOL;
}

function expectException(
    string $name,
    callable $callback,
    string $class,
    string $messagePart,
    int &$passed,
    int &$failed
): void {
    try {
        $callback();
    } catch (Throwable $e) {
        check(
            $name,
            $e instanceof $class && str_contains($e->getMessage(), $messagePart),
            sprintf('实际异常：%s: %s', get_class($e), $e->getMessage()),
            $passed,
            $failed
        );

        return;
    }

    check($name, false, '未抛出预期异常', $passed, $failed);
}

function removeDirectory(string $directory): void
{
    if (!is_dir($directory)) {
        return;
    }

    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($items as $item) {
        if ($item->isDir()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }

    rmdir($directory);
}
