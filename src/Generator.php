<?php
declare(strict_types=1);

namespace Initearth\ThinkHtml;

use think\Template;
use Initearth\ThinkHtml\Exception\GenerateException;

/**
 * 静态网站生成器
 *
 * 读取模板目录或模板文件，结合站点数据与页面数据渲染，
 * 并将结果写入输出目录，最终返回生成的 HTML 文件路径。
 */
class Generator
{
    protected array $config;

    /**
     * 内置默认配置，与 config/think_html.php 保持一致，便于脱离 ThinkPHP 独立使用
     */
    protected array $defaults = [
        'template_path'     => null,
        'output_path'       => null,
        'default_template'  => 'index',
        'template_rules'    => ['article' => 'detail', 'category' => 'list'],
        'template_fallback' => ['default'],
        'view_suffix'       => 'html',
        'cache_path'        => null,
        'overwrite'         => 'always',
        'suffix'            => 'html',
        'allowed_suffixes'  => ['html', 'htm', 'shtml'],
        'charset'           => 'utf-8',
        'tpl_begin'         => '{',
        'tpl_end'           => '}',
        'taglib_begin'      => '{',
        'taglib_end'        => '}',
        'template_config'   => [],
        'debug'             => false,
    ];

    public function __construct(array $config = [])
    {
        $this->config = array_merge($this->defaults, $config);
        $this->validateConfig();
    }

    /**
     * 生成单个静态页面
     *
     * @param array $data 页面数据，包含 site_id（站点根目录）、titleurl（HTML 路径）、template（模板名）等字段
     *
     * @return string 生成文件的绝对路径
     */
    public function make(array $data): string
    {
        if (array_key_exists('data', $data)) {
            throw new GenerateException('数据字段 data 为模板保留字段，不能由调用方传入');
        }

        $siteId   = $this->resolveSiteId((string) ($data['site_id'] ?? ''));
        $relative = $this->resolveRelativePath((string) ($data['titleurl'] ?? ''));

        if ($siteId !== '') {
            $relative = $siteId . '/' . $relative;
        }

        $this->assertSafeRelative($relative);

        $root   = $this->outputRoot();
        $target = $root . '/' . $relative;

        $this->assertWithinRoot($root, $target);
        $this->ensureDirectory(dirname($target));

        if ($this->shouldSkip($target, $data)) {
            $this->debug($target);

            return $target;
        }

        $html = $this->convertCharset($this->render($data));

        $this->writeFile($target, $html);
        $this->debug($target);

        return $target;
    }

    /**
     * 生成首页，默认使用 index 模板
     */
    public function makeIndex(array $data): string
    {
        return $this->make($this->withTemplate($data, 'index'));
    }

    /**
     * 生成列表页，默认使用 list 模板，并补全分页默认值
     */
    public function makeList(array $data): string
    {
        $data = $this->withTemplate($data, 'list');

        if (!array_key_exists('pagination', $data)) {
            $data['pagination'] = ['page' => 1, 'pages' => 1, 'prev' => '', 'next' => ''];
        }

        return $this->make($data);
    }

    /**
     * 生成内容页，默认使用 detail 模板
     */
    public function makeDetail(array $data): string
    {
        return $this->make($this->withTemplate($data, 'detail'));
    }

    /**
     * 生成自定义页面，必须显式指定 template
     */
    public function makeCustom(array $data): string
    {
        if (trim((string) ($data['template'] ?? '')) === '') {
            throw new GenerateException('自定义页面必须通过 template 指定模板');
        }

        return $this->make($data);
    }

    /**
     * 为语义接口设置默认模板，不覆盖调用方显式指定的模板
     */
    protected function withTemplate(array $data, string $template): array
    {
        if (trim((string) ($data['template'] ?? '')) === '') {
            $data['template'] = $template;
        }

        return $data;
    }

    /**
     * 校验构造配置，尽早暴露错误配置
     */
    protected function validateConfig(): void
    {
        $suffix = strtolower(ltrim((string) $this->config['suffix'], '.'));

        if (!$this->isAllowedSuffix($suffix)) {
            throw new GenerateException(sprintf('输出扩展名 [%s] 不在允许列表中', $suffix));
        }

        $this->config['suffix'] = $suffix;

        $viewSuffix = ltrim((string) $this->config['view_suffix'], '.');

        if ($viewSuffix === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $viewSuffix)) {
            throw new GenerateException(sprintf('模板后缀 [%s] 不合法', $viewSuffix));
        }

        $this->config['view_suffix'] = $viewSuffix;

        if (!is_array($this->config['template_rules']) || !is_array($this->config['template_fallback'])) {
            throw new GenerateException('template_rules 与 template_fallback 必须是数组');
        }

        if (!is_array($this->config['template_config']) || !is_array($this->config['allowed_suffixes'])) {
            throw new GenerateException('template_config 与 allowed_suffixes 必须是数组');
        }

        if (!preg_match('/^[A-Za-z0-9_-]+$/', (string) $this->config['charset'])) {
            throw new GenerateException(sprintf('字符编码 [%s] 不合法', $this->config['charset']));
        }

        $this->overwriteMode();
    }

    /**
     * 规范化站点 ID，作为输出根目录下的站点目录名
     */
    protected function resolveSiteId(string $site_id): string
    {
        $site_id = trim($site_id);

        if ($site_id === '') {
            return '';
        }

        if (!preg_match('/^[0-9A-Za-z_-]+$/', $site_id)) {
            throw new GenerateException(sprintf(
                'site_id [%s] 不合法，仅允许字母、数字、下划线和短横线',
                $site_id
            ));
        }

        return $site_id;
    }

    /**
     * 解析 titleurl 或自定义路径，得到相对于输出根目录的安全路径
     */
    public function resolveRelativePath(string $path): string
    {
        $path = trim($path);

        if ($path !== '' && preg_match('#^([a-z][a-z0-9+.\-]*)://#i', $path, $matches)) {
            if (!in_array(strtolower($matches[1]), ['http', 'https'], true)) {
                throw new GenerateException(sprintf('不支持的 URL 协议：%s', $matches[1]));
            }

            $parsed = parse_url($path, PHP_URL_PATH);
            $path   = is_string($parsed) ? $parsed : '';
        }

        if (str_starts_with($path, '//')) {
            throw new GenerateException('不支持协议相对 URL，请使用站内路径');
        }

        $path = str_replace('\\', '/', $path);

        if (str_contains($path, '?') || str_contains($path, '#')) {
            $path = (string) preg_split('/[?#]/', $path, 2)[0];
        }

        $path        = ltrim($path, '/');
        $isDirectory = str_ends_with($path, '/');
        $segments    = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                array_pop($segments);
                continue;
            }

            if (preg_match('/[\x00-\x1F<>:"|?*]/', $segment)) {
                throw new GenerateException(sprintf('titleurl 包含非法字符：%s', $segment));
            }

            $segment = rtrim($segment, '. ');

            if ($segment === '') {
                continue;
            }

            $name = pathinfo($segment, PATHINFO_FILENAME);

            if (preg_match('/^(con|prn|aux|nul|com[1-9]|lpt[1-9])$/i', $name)) {
                throw new GenerateException(sprintf('titleurl 使用了系统保留名称：%s', $segment));
            }

            $segments[] = $segment;
        }

        if ($segments === []) {
            return 'index.' . $this->config['suffix'];
        }

        $path = implode('/', $segments);

        if ($isDirectory) {
            $path .= '/index';
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if ($extension === '') {
            $path .= '.' . $this->config['suffix'];
        } elseif (!$this->isAllowedSuffix($extension)) {
            throw new GenerateException(sprintf('不允许生成扩展名为 [%s] 的静态文件', $extension));
        }

        return $path;
    }

    /**
     * 渲染模板并返回 HTML 内容
     */
    protected function render(array $data): string
    {
        $templateFile = $this->resolveTemplateFile($data);
        $template     = basename($templateFile);
        $engine       = $this->engine(dirname($templateFile));

        $vars = $data;
        $vars['data'] = $data;

        $level = ob_get_level();
        ob_start();
        ob_implicit_flush(false);

        try {
            $engine->fetch($templateFile, $vars);
            $html = ob_get_clean();
        } catch (\Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            throw new GenerateException(
                sprintf('渲染模板 [%s] 失败：%s', $template, $e->getMessage()),
                0,
                $e
            );
        }

        if (!is_string($html)) {
            throw new GenerateException(sprintf('渲染模板 [%s] 失败：输出缓冲异常', $template));
        }

        return $html;
    }

    /**
     * 确定使用的模板名称
     */
    protected function resolveTemplate(array $data): string
    {
        $template = trim((string) ($data['template'] ?? ''));

        if ($template === '') {
            foreach ($this->config['template_rules'] as $key => $name) {
                if (array_key_exists((string) $key, $data)) {
                    $template = (string) $name;
                    break;
                }
            }
        }

        if ($template === '') {
            $template = (string) $this->config['default_template'];
        }

        return $this->normalizeTemplateName($template);
    }

    /**
     * 校验模板名，避免通过模板名穿越目录
     */
    protected function normalizeTemplateName(string $template): string
    {
        $template = trim(str_replace('\\', '/', $template), '/');
        $segments = [];

        foreach (explode('/', $template) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..' || !preg_match('/^[0-9A-Za-z_.-]+$/', $segment)) {
                throw new GenerateException(sprintf('模板名称 [%s] 不合法', $template));
            }

            $segments[] = $segment;
        }

        if ($segments === []) {
            throw new GenerateException('模板名称不能为空');
        }

        $name   = implode('/', $segments);
        $suffix = '.' . $this->config['view_suffix'];

        if (str_ends_with($name, $suffix)) {
            $name = substr($name, 0, -strlen($suffix));
        }

        if ($name === '') {
            throw new GenerateException('模板名称不能为空');
        }

        return $name;
    }

    /**
     * 创建模板引擎实例
     */
    protected function engine(string $viewDir): Template
    {
        if (!class_exists(Template::class)) {
            throw new GenerateException(
                '未检测到模板引擎 think\Template，请先安装 topthink/think-view（ThinkPHP 8 项目默认已内置）'
            );
        }

        $cachePath = $this->cacheRoot();
        $this->ensureDirectory($cachePath);

        $config = array_merge((array) $this->config['template_config'], [
            'view_path'    => rtrim(str_replace('\\', '/', $viewDir), '/') . '/',
            'view_suffix'  => $this->config['view_suffix'],
            'cache_path'   => $cachePath . '/',
            'tpl_begin'    => $this->config['tpl_begin'],
            'tpl_end'      => $this->config['tpl_end'],
            'taglib_begin' => $this->config['taglib_begin'],
            'taglib_end'   => $this->config['taglib_end'],
        ]);

        return new Template($config);
    }

    /**
     * 定位模板文件
     *
     * 模板路径支持模板目录（template）或模板文件（template/default.html）
     */
    protected function resolveTemplateFile(array $data): string
    {
        $names = $this->fallbackNames($this->resolveTemplate($data));
        $configured = $this->config['template_path'];

        if (is_string($configured) && trim($configured) !== '') {
            $path = rtrim(str_replace('\\', '/', trim($configured)), '/');
            $file = $this->locateTemplate($path, $names);

            if ($file === null) {
                throw new GenerateException(sprintf(
                    '配置的模板路径未找到可用模板：%s（已尝试：%s）',
                    $configured,
                    implode('、', $names)
                ));
            }

            return $file;
        }

        $candidates = [];
        $base       = $this->basePath();

        if ($base !== null) {
            $candidates[] = $base . '/template';
        }

        $candidates[] = rtrim(str_replace('\\', '/', (string) getcwd()), '/') . '/template';
        $candidates[] = rtrim(str_replace('\\', '/', dirname(__DIR__)), '/') . '/template';

        foreach (array_unique($candidates) as $dir) {
            $file = $this->locateTemplate($dir, $names);

            if ($file !== null) {
                return $file;
            }
        }

        throw new GenerateException(sprintf(
            '未找到模板文件，已尝试模板：%s；自动探测目录：%s',
            implode('、', $names),
            implode('、', $candidates)
        ));
    }

    /**
     * 模板回退列表：仅包含选定模板与显式配置的候选，不会自动回退到 index
     *
     * @return string[]
     */
    protected function fallbackNames(string $selected): array
    {
        $names = [$selected];

        foreach ($this->config['template_fallback'] as $name) {
            $names[] = $this->normalizeTemplateName((string) $name);
        }

        return array_values(array_unique($names));
    }

    /**
     * 在文件或目录中查找匹配的模板文件
     *
     * @param string[] $names
     */
    protected function locateTemplate(string $path, array $names): ?string
    {
        $path   = rtrim(str_replace('\\', '/', $path), '/');
        $suffix = '.' . ltrim((string) $this->config['view_suffix'], '.');

        if (is_file($path)) {
            return $path;
        }

        if (is_file($path . $suffix)) {
            return $path . $suffix;
        }

        if (!is_dir($path)) {
            return null;
        }

        foreach ($names as $name) {
            $file = $path . '/' . $name . $suffix;

            if (is_file($file)) {
                return $file;
            }
        }

        return null;
    }

    /**
     * 静态文件输出根目录
     */
    protected function outputRoot(): string
    {
        $root = $this->config['output_path'];

        if (!is_string($root) || $root === '') {
            if (function_exists('public_path')) {
                $root = public_path();
            } elseif (($base = $this->basePath()) !== null) {
                $root = $base . '/public';
            } else {
                $root = (string) getcwd() . '/public';
            }
        }

        $root = str_replace('\\', '/', $root);

        if (!str_starts_with($root, '/') && !preg_match('#^[A-Za-z]:/#', $root)) {
            $root = rtrim(str_replace('\\', '/', (string) getcwd()), '/') . '/' . $root;
        }

        return rtrim($root, '/');
    }

    /**
     * 模板编译缓存目录
     */
    protected function cacheRoot(): string
    {
        $path = $this->config['cache_path'];

        if (!is_string($path) || $path === '') {
            if (function_exists('runtime_path')) {
                $path = rtrim(str_replace('\\', '/', (string) runtime_path()), '/') . '/html';
            } else {
                $path = sys_get_temp_dir() . '/think_html/runtime';
            }
        }

        return rtrim(str_replace('\\', '/', $path), '/');
    }

    /**
     * ThinkPHP 应用根目录，独立使用时返回 null
     */
    protected function basePath(): ?string
    {
        if (function_exists('base_path')) {
            return rtrim(str_replace('\\', '/', base_path()), '/');
        }

        return null;
    }

    /**
     * 判断是否可以跳过写入
     */
    protected function shouldSkip(string $target, array $data): bool
    {
        $mode = $this->overwriteMode();

        if ($mode === 'always' || !is_file($target)) {
            return false;
        }

        if ($mode === 'never') {
            return true;
        }

        $sourceTime = $this->sourceMtime($this->resolveTemplateFile($data));
        $targetTime = filemtime($target);

        if ($sourceTime === false || $targetTime === false) {
            return false;
        }

        return $targetTime >= $sourceTime;
    }

    /**
     * 模板及其同目录文件的最后修改时间，用于增量生成
     */
    protected function sourceMtime(string $templateFile): int|false
    {
        $mtime    = filemtime($templateFile);
        $suffix   = '.' . ltrim((string) $this->config['view_suffix'], '.');
        $siblings = glob(dirname($templateFile) . '/*' . $suffix, GLOB_NOSORT) ?: [];

        foreach ($siblings as $file) {
            $time = filemtime($file);

            if ($time !== false && ($mtime === false || $time > $mtime)) {
                $mtime = $time;
            }
        }

        return $mtime;
    }

    /**
     * overwrite 配置归一化为 always / never / if_newer
     */
    protected function overwriteMode(): string
    {
        $value = $this->config['overwrite'];

        if (is_bool($value)) {
            return $value ? 'always' : 'never';
        }

        $mode = is_string($value) ? strtolower(trim($value)) : '';

        if (!in_array($mode, ['always', 'never', 'if_newer'], true)) {
            throw new GenerateException(sprintf('overwrite 配置 [%s] 不支持', is_scalar($value) ? (string) $value : gettype($value)));
        }

        return $mode;
    }

    /**
     * 扩展到目标文件中的字符编码，并同步 meta 声明
     */
    protected function convertCharset(string $html): string
    {
        $charset = strtolower((string) $this->config['charset']);

        if (in_array($charset, ['utf-8', 'utf8'], true)) {
            return $html;
        }

        if (!function_exists('mb_convert_encoding')) {
            throw new GenerateException('转换字符编码需要 mbstring 扩展');
        }

        $html = mb_convert_encoding($html, $this->config['charset'], 'UTF-8');

        return (string) preg_replace(
            '/<meta\s+charset=["\']?utf-8["\']?\s*\/?>/i',
            '<meta charset="' . $this->config['charset'] . '">',
            $html
        );
    }

    /**
     * 先写临时文件再重命名，避免生成半截页面
     */
    protected function writeFile(string $target, string $html): void
    {
        $tmp = $target . '.' . bin2hex(random_bytes(6)) . '.tmp';

        try {
            if (file_put_contents($tmp, $html, LOCK_EX) === false) {
                throw new GenerateException(sprintf('写入静态文件失败：%s', $tmp));
            }

            if (is_file($target) && PHP_OS_FAMILY === 'Windows' && !@unlink($target)) {
                throw new GenerateException(sprintf('无法替换已存在的静态文件：%s', $target));
            }

            if (!@rename($tmp, $target)) {
                throw new GenerateException(sprintf('无法写入静态文件：%s', $target));
            }
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    /**
     * 确保相对路径没有绝对段或跨目录段
     */
    protected function assertSafeRelative(string $relative): void
    {
        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new GenerateException(sprintf('非法的输出路径：%s', $relative));
            }
        }
    }

    /**
     * 确保写入目标位于输出根目录内
     */
    protected function assertWithinRoot(string $root, string $target): void
    {
        if ($root === '' || !str_starts_with(str_replace('\\', '/', $target), $root . '/')) {
            throw new GenerateException(sprintf('输出路径 [%s] 超出输出根目录 [%s]', $target, $root));
        }
    }

    protected function isAllowedSuffix(string $suffix): bool
    {
        foreach ($this->config['allowed_suffixes'] as $allowed) {
            if (strtolower(ltrim((string) $allowed, '.')) === $suffix) {
                return true;
            }
        }

        return false;
    }

    protected function ensureDirectory(string $directory): void
    {
        if (is_dir($directory)) {
            return;
        }

        if (!mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new GenerateException(sprintf('无法创建目录：%s', $directory));
        }
    }

    protected function debug(string $file): void
    {
        if ($this->config['debug']) {
            echo $file . PHP_EOL;
        }
    }
}
