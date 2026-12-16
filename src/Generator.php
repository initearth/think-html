<?php

declare(strict_types=1);

namespace Initearth\ThinkHtml;

use Initearth\ThinkHtml\contract\GeneratorInterface;
use Initearth\ThinkHtml\exception\GenerateException;
use Psr\Log\LoggerInterface;
use think\Template;

/**
 * Generates static HTML files from ThinkPHP templates.
 *
 * The class owns template resolution, path validation, rendering and atomic
 * writes. It can be instantiated without the ThinkPHP container.
 */
final class Generator implements GeneratorInterface
{
    private const string DEFAULT_TEMPLATE = 'index';

    /** @var array<string, mixed> */
    private readonly array $config;

    /**
     * @param array<string, mixed> $config
     *
     * @throws GenerateException
     */
    public function __construct(array $config = [])
    {
        /** @var array<string, mixed> $default */
        $default = require __DIR__ . '/config.php';

        /** @var array<string, mixed> $merged */
        $merged = array_merge($default, $config);

        $this->config = $this->normalizeConfig($merged);
    }

    public function make(array $data): string
    {
        if (array_key_exists('data', $data)) {
            throw new GenerateException('The data key is reserved for template variables.');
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

    public function makeIndex(array $data): string
    {
        return $this->make($this->withTemplate($data, self::DEFAULT_TEMPLATE));
    }

    public function makeList(array $data): string
    {
        $data = $this->withTemplate($data, 'list');

        if (!array_key_exists('pagination', $data)) {
            $data['pagination'] = ['page' => 1, 'pages' => 1, 'prev' => '', 'next' => ''];
        }

        return $this->make($data);
    }

    public function makeDetail(array $data): string
    {
        return $this->make($this->withTemplate($data, 'detail'));
    }

    public function makeCustom(array $data): string
    {
        if (trim((string) ($data['template'] ?? '')) === '') {
            throw new GenerateException('A custom page requires an explicit template.');
        }

        return $this->make($data);
    }

    /**
     * Resolve a title URL into a safe relative output path.
     *
     * @throws GenerateException
     */
    public function resolveRelativePath(string $path): string
    {
        $path = trim($path);

        if ($path !== '' && preg_match('#^([a-z][a-z0-9+.\-]*)://#i', $path, $matches) === 1) {
            if (!in_array(strtolower($matches[1]), ['http', 'https'], true)) {
                throw new GenerateException(sprintf('Unsupported URL scheme: %s', $matches[1]));
            }

            $parsed = parse_url($path, PHP_URL_PATH);
            $path   = is_string($parsed) ? $parsed : '';
        }

        if (str_starts_with($path, '//')) {
            throw new GenerateException('Protocol-relative URLs are not supported.');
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

            if (preg_match('/[\x00-\x1F<>:"|?*]/', $segment) === 1) {
                throw new GenerateException(sprintf('Invalid character in titleurl: %s', $segment));
            }

            $segment = rtrim($segment, '. ');

            if ($segment === '') {
                continue;
            }

            $name = pathinfo($segment, PATHINFO_FILENAME);

            if (preg_match('/^(con|prn|aux|nul|com[1-9]|lpt[1-9])$/i', $name) === 1) {
                throw new GenerateException(sprintf('Reserved file name in titleurl: %s', $segment));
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
            return $path . '.' . $this->config['suffix'];
        }

        /** @var array<int, mixed> $allowed */
        $allowed = $this->config['allowed_suffixes'];

        if (!$this->isAllowedSuffix($extension, $allowed)) {
            throw new GenerateException(sprintf('Output extension [%s] is not allowed.', $extension));
        }

        return $path;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws GenerateException
     */
    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     *
     * @throws GenerateException
     */
    protected function normalizeConfig(array $config): array
    {
        /** @var array<int, mixed> $allowed */
        $allowed = $config['allowed_suffixes'] ?? [];

        $suffix = strtolower(ltrim((string) ($config['suffix'] ?? ''), '.'));

        if (!$this->isAllowedSuffix($suffix, $allowed)) {
            throw new GenerateException(sprintf('Configured suffix [%s] is not allowed.', $suffix));
        }

        $config['suffix'] = $suffix;

        $viewSuffix = ltrim((string) ($config['view_suffix'] ?? ''), '.');

        if ($viewSuffix === '' || preg_match('/^[A-Za-z0-9_-]+$/', $viewSuffix) !== 1) {
            throw new GenerateException(sprintf('Invalid view suffix [%s].', $viewSuffix));
        }

        $config['view_suffix'] = $viewSuffix;

        if (!is_array($config['template_rules'] ?? null)) {
            throw new GenerateException('template_rules must be an array.');
        }

        foreach ($config['template_rules'] as $name) {
            if (!is_string($name)) {
                throw new GenerateException('template_rules values must be strings.');
            }
        }

        if (!is_array($config['template_fallback'] ?? null) || !is_array($config['allowed_suffixes'] ?? null) || !is_array($config['template_config'] ?? null)) {
            throw new GenerateException('template_fallback, allowed_suffixes and template_config must be arrays.');
        }

        if (preg_match('/^[A-Za-z0-9_-]+$/', (string) ($config['charset'] ?? '')) !== 1) {
            throw new GenerateException(sprintf('Invalid charset [%s].', $config['charset'] ?? ''));
        }

        $this->normalizeOverwriteMode($config['overwrite'] ?? null);

        return $config;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    protected function withTemplate(array $data, string $template): array
    {
        if (trim((string) ($data['template'] ?? '')) === '') {
            $data['template'] = $template;
        }

        return $data;
    }

    /**
     * @throws GenerateException
     */
    protected function resolveSiteId(string $siteId): string
    {
        $siteId = trim($siteId);

        if ($siteId === '') {
            return '';
        }

        if (preg_match('/^[0-9A-Za-z_-]+$/', $siteId) !== 1) {
            throw new GenerateException(sprintf('Invalid site_id [%s].', $siteId));
        }

        return $siteId;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws GenerateException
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
                sprintf('Failed to render template [%s]: %s', $template, $e->getMessage()),
                0,
                $e
            );
        }

        if (!is_string($html)) {
            throw new GenerateException(sprintf('Failed to capture output for template [%s].', $template));
        }

        return $html;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws GenerateException
     */
    protected function resolveTemplate(array $data): string
    {
        $template = trim((string) ($data['template'] ?? ''));

        if ($template === '') {
            /** @var array<string, mixed> $rules */
            $rules = $this->config['template_rules'];

            foreach ($rules as $key => $name) {
                if (array_key_exists((string) $key, $data)) {
                    $template = (string) $name;
                    break;
                }
            }
        }

        if ($template === '') {
            $template = (string) ($this->config['default_template'] ?: self::DEFAULT_TEMPLATE);
        }

        return $this->normalizeTemplateName($template);
    }

    /**
     * @throws GenerateException
     */
    protected function normalizeTemplateName(string $template): string
    {
        $template = trim(str_replace('\\', '/', $template), '/');
        $segments = [];

        foreach (explode('/', $template) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..' || preg_match('/^[0-9A-Za-z_.-]+$/', $segment) !== 1) {
                throw new GenerateException(sprintf('Invalid template name [%s].', $template));
            }

            $segments[] = $segment;
        }

        if ($segments === []) {
            throw new GenerateException('The template name cannot be empty.');
        }

        $name   = implode('/', $segments);
        $suffix = '.' . $this->config['view_suffix'];

        if (str_ends_with($name, $suffix)) {
            $name = substr($name, 0, -strlen($suffix));
        }

        if ($name === '') {
            throw new GenerateException('The template name cannot be empty.');
        }

        return $name;
    }

    /**
     * @throws GenerateException
     */
    protected function engine(string $viewDir): Template
    {
        if (!class_exists(Template::class)) {
            throw new GenerateException('think\\Template is unavailable. Install topthink/think-template.');
        }

        $cachePath = $this->cacheRoot();
        $this->ensureDirectory($cachePath);

        /** @var array<string, mixed> $extra */
        $extra = $this->config['template_config'];

        return new Template(array_merge($extra, [
            'view_path'    => rtrim(str_replace('\\', '/', $viewDir), '/') . '/',
            'view_suffix'  => $this->config['view_suffix'],
            'cache_path'   => $cachePath . '/',
            'tpl_begin'    => $this->config['tpl_begin'] ?? '{',
            'tpl_end'      => $this->config['tpl_end'] ?? '}',
            'taglib_begin' => $this->config['taglib_begin'] ?? '{',
            'taglib_end'   => $this->config['taglib_end'] ?? '}',
        ]));
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws GenerateException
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
                    'No template found in configured path [%s]; tried: %s.',
                    $configured,
                    implode(', ', $names)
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
            'No template found; tried: %s. Directories: %s.',
            implode(', ', $names),
            implode(', ', $candidates)
        ));
    }

    /**
     * @return string[]
     *
     * @throws GenerateException
     */
    protected function fallbackNames(string $selected): array
    {
        $names = [$selected];

        /** @var array<int, mixed> $fallback */
        $fallback = $this->config['template_fallback'];

        foreach ($fallback as $name) {
            $names[] = $this->normalizeTemplateName((string) $name);
        }

        return array_values(array_unique($names));
    }

    /**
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

        $root = str_replace('\\', '/', (string) $root);

        if (!str_starts_with($root, '/') && preg_match('#^[A-Za-z]:/#', $root) !== 1) {
            $root = rtrim(str_replace('\\', '/', (string) getcwd()), '/') . '/' . $root;
        }

        return rtrim($root, '/');
    }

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

    protected function basePath(): ?string
    {
        if (function_exists('base_path')) {
            return rtrim(str_replace('\\', '/', base_path()), '/');
        }

        return null;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws GenerateException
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
     * @throws GenerateException
     */
    protected function overwriteMode(): string
    {
        return $this->normalizeOverwriteMode($this->config['overwrite']);
    }

    /**
     * @throws GenerateException
     */
    protected function normalizeOverwriteMode(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'always' : 'never';
        }

        $mode = is_string($value) ? strtolower(trim($value)) : '';

        if (!in_array($mode, ['always', 'never', 'if_newer'], true)) {
            throw new GenerateException('overwrite must be always, never or if_newer.');
        }

        return $mode;
    }

    /**
     * @throws GenerateException
     */
    protected function convertCharset(string $html): string
    {
        $charset = strtolower((string) $this->config['charset']);

        if (in_array($charset, ['utf-8', 'utf8'], true)) {
            return $html;
        }

        if (!function_exists('mb_convert_encoding')) {
            throw new GenerateException('Charset conversion requires the mbstring extension.');
        }

        $converted = (string) mb_convert_encoding($html, $this->config['charset'], 'UTF-8');

        return (string) preg_replace(
            '/<meta\s+charset=["\']?utf-8["\']?\s*\/?>/i',
            '<meta charset="' . $this->config['charset'] . '">',
            $converted
        );
    }

    /**
     * @throws GenerateException
     */
    protected function writeFile(string $target, string $html): void
    {
        try {
            $tmp = $target . '.' . bin2hex(random_bytes(6)) . '.tmp';
        } catch (\Throwable $e) {
            throw new GenerateException('Failed to create a temporary file name.', 0, $e);
        }

        try {
            if (file_put_contents($tmp, $html, LOCK_EX) === false) {
                throw new GenerateException(sprintf('Failed to write temporary file [%s].', $tmp));
            }

            if (is_file($target) && PHP_OS_FAMILY === 'Windows' && !@unlink($target)) {
                throw new GenerateException(sprintf('Failed to replace existing file [%s].', $target));
            }

            if (!@rename($tmp, $target)) {
                throw new GenerateException(sprintf('Failed to move temporary file to [%s].', $target));
            }
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    /**
     * @throws GenerateException
     */
    protected function assertSafeRelative(string $relative): void
    {
        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new GenerateException(sprintf('Unsafe relative path [%s].', $relative));
            }
        }
    }

    /**
     * @throws GenerateException
     */
    protected function assertWithinRoot(string $root, string $target): void
    {
        if ($root === '' || !str_starts_with(str_replace('\\', '/', $target), $root . '/')) {
            throw new GenerateException(sprintf('Target [%s] escapes output root [%s].', $target, $root));
        }
    }

    /**
     * @param array<int, mixed> $allowed
     */
    protected function isAllowedSuffix(string $suffix, array $allowed): bool
    {
        foreach ($allowed as $item) {
            if (strtolower(ltrim((string) $item, '.')) === $suffix) {
                return true;
            }
        }

        return false;
    }

    /**
     * @throws GenerateException
     */
    protected function ensureDirectory(string $directory): void
    {
        if (is_dir($directory)) {
            return;
        }

        if (!mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new GenerateException(sprintf('Failed to create directory [%s].', $directory));
        }
    }

    protected function debug(string $file): void
    {
        $logger = $this->config['logger'] ?? null;

        if ($logger instanceof LoggerInterface) {
            $logger->debug('Static HTML generated.', ['file' => $file]);
        }
    }
}
