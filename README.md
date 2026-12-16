# think-html

基于 ThinkPHP 8.1 的静态 HTML 生成扩展包。读取模板目录或模板文件，结合页面数据渲染并原子写入静态文件。

**安装不等于启用**：服务由 Composer 自动注册；模板目录、输出目录等均为可选配置，包内默认值开箱可用。

特性：

- 提供首页、列表页、内容页、自定义页面四个语义接口。
- 模板选择与回退分离，严格模式可拒绝静默回退。
- 路径、扩展名、模板名安全校验，输出根目录隔离。
- 原子写与 `always / never / if_newer` 写入策略。
- 核心逻辑脱离容器可独立实例化，框架适配收敛在 `Service`。
- PSR-3 日志、可选 Facade、可发布的包内默认配置。

## 环境要求

- PHP >= 8.4
- ThinkPHP >= 8.1
- `topthink/think-template` ^3.0（随包声明，作为渲染依赖）

## 安装

```bash
composer require initearth/think-html
```

服务通过 `extra.think.services` 自动注册。若未生效：

```bash
php think service:discover
```

可选发布配置：

```bash
php think config:publish think_html
```

## 启用与手动能力

本包不自动挂载中间件、不注册全局事件、不覆盖用户路由。无需手动开启基础生成能力。

- 使用 Facade：直接在业务代码调用 `Initearth\ThinkHtml\facade\Html`。
- 使用日志：在配置中传入实现 `Psr\Log\LoggerInterface` 的 `logger`。
- 发布配置：执行上面的 `config:publish` 命令后修改 `config/think_html.php`。

## 配置

包内默认配置位于 `src/config.php`，对应配置键 `think_html`。

| 配置项 | 类型 | 默认值 | 说明 |
| --- | --- | --- | --- |
| `template_path` | `string\|null` | `null` | 模板目录或模板文件；配置后不再自动探测其他目录 |
| `output_path` | `string\|null` | `null` | 输出根目录，默认项目 `public` |
| `default_template` | `string` | `index` | 未指定模板且未命中规则时使用 |
| `template_rules` | `array` | `article→detail, category→list` | 数据键到模板名的映射 |
| `template_fallback` | `array` | `['default']` | 模板缺失时的回退候选；空数组为严格模式 |
| `view_suffix` | `string` | `html` | 模板文件后缀 |
| `cache_path` | `string\|null` | `null` | 编译缓存目录，默认 `runtime/html` |
| `overwrite` | `string` | `always` | `always / never / if_newer` |
| `suffix` | `string` | `html` | 无扩展名路径补全后缀 |
| `allowed_suffixes` | `array` | `html, htm, shtml` | 允许的输出扩展名 |
| `charset` | `string` | `utf-8` | 非 UTF-8 需要 mbstring |
| `template_config` | `array` | `[]` | 透传给 `think\Template` 的配置 |
| `logger` | `LoggerInterface\|null` | `null` | PSR-3 日志器 |

## 快速开始

```php
use Initearth\ThinkHtml\Generator;

$generator = app(Generator::class);

$file = $generator->make([
    'site_id'      => '10001',
    'titleurl'     => '/article/123.html',
    'template'     => 'detail',
    'page_title'   => '文章标题',
    'content_html' => '<p>正文</p>',
]);
```

生成结果：`public/10001/article/123.html`。

### 数据字段

| 字段 | 说明 |
| --- | --- |
| `site_id` | 站点目录名，仅允许字母、数字、下划线和短横线 |
| `titleurl` | 站内路径或 http(s) URL；空值输出 `index.html`，以 `/` 结尾输出目录首页 |
| `template` | 模板名，支持子目录，禁止 `..` 穿越 |
| `data` | 保留字段，由生成器注入为完整数据 |
| 其他字段 | 平铺为模板变量 |

## 四类页面接口

| 接口 | 默认模板 | 说明 |
| --- | --- | --- |
| `makeIndex()` | `index` | 首页 |
| `makeList()` | `list` | 列表页，自动补 `pagination` 默认值 |
| `makeDetail()` | `detail` | 内容页 |
| `makeCustom()` | 无 | 自定义页面，必须显式传 `template` |

```php
$generator->makeIndex([
    'site_id'  => '10001',
    'titleurl' => '/',
]);

$generator->makeList([
    'site_id'    => '10001',
    'titleurl'   => '/news/',
    'page_title' => '新闻中心',
    'articles'   => $articles,
    'pagination' => ['page' => 1, 'pages' => 3, 'prev' => '', 'next' => '/news/2.html'],
]);

$generator->makeDetail([
    'site_id'      => '10001',
    'titleurl'     => '/article/123.html',
    'page_title'   => '文章标题',
    'content_html' => '<p>正文</p>',
]);

$generator->makeCustom([
    'site_id'  => '10001',
    'titleurl' => '/about',
    'template' => 'about',
]);
```

也可使用 Facade：

```php
use Initearth\ThinkHtml\facade\Html;

Html::makeList($data);
```

四个接口共享同一套路径校验、回退规则和写入策略。

## 列表页分页

分页数据由调用方计算，生成器只负责渲染。`list` 模板示例：

```html
{volist name="articles" id="a"}
    <li><a href="{$a.url}">{$a.title}</a></li>
{/volist}

{if condition="$pagination.pages > 1"}
<div class="pagination">
    {if condition="$pagination.prev != ''"}<a href="{$pagination.prev}">上一页</a>{/if}
    <span>{$pagination.page}/{$pagination.pages}</span>
    {if condition="$pagination.next != ''"}<a href="{$pagination.next}">下一页</a>{/if}
</div>
{/if}
```

逐页生成：

```php
$total   = 57;
$perPage = 10;
$pages   = (int) ceil($total / $perPage);

for ($page = 1; $page <= $pages; $page++) {
    $generator->makeList([
        'site_id'    => '10001',
        'titleurl'   => $page === 1 ? '/news/' : "/news/{$page}.html",
        'page_title' => '新闻中心',
        'articles'   => getArticles($page, $perPage),
        'pagination' => [
            'page' => $page,
            'pages' => $pages,
            'prev' => $page > 1 ? ($page === 2 ? '/news/' : '/news/' . ($page - 1) . '.html') : '',
            'next' => $page < $pages ? '/news/' . ($page + 1) . '.html' : '',
        ],
    ]);
}
```

`titleurl` 会剥离查询串，静态分页不要使用 `?page=2`。

## 模板选择

1. 显式 `$data['template']`；
2. 按 `template_rules` 匹配数据键；
3. 使用 `default_template`。

模板缺失时仅按 `template_fallback` 回退，默认只回退 `default.html`。配置 `[]` 开启严格模式。

## 模板目录

```text
template/
├── default.html
├── index.html
├── list.html
└── detail.html
```

未配置 `template_path` 时，探测顺序为：项目根目录 `template` → 当前工作目录 `template` → 包内 `template`。

## 扩展点

- 替换实现：容器绑定 `GeneratorInterface::class` 即可。
- 自定义模板引擎参数：配置 `template_config`。
- 日志：配置任意 PSR-3 `logger`。
- Facade：`Initearth\ThinkHtml\facade\Html`。

## 常见问题

- **生成文件不在预期目录？** 检查 `site_id` 与 `titleurl` 规则，输出为 `输出目录/site_id/titleurl`。
- **模板没有命中？** 检查 `template_fallback`；严格模式下缺失会抛异常。
- **为什么要避免 `?page=2`？** 静态文件按路径落盘，查询串会被剥离。
- **`if_newer` 为何没重建？** 它只依据模板文件修改时间，数据变更不会触发重写。

## 开发与测试

```bash
composer install
composer test
composer cs-fix
composer analyse
```

## 变更与许可

详见 `CHANGELOG.md` 与 `LICENSE`。

## ThinkPHP-PanGu - 盘古ThinkPHP开源索引!
面向 ThinkPHP 的开源工程索引：组件、框架、服务与发布工具，按能力组织，持续整理。
仓库地址：**<https://github.com/initearth/ThinkPHP-PanGu/>**
在线站点：**<https://initearth.github.io/ThinkPHP-PanGu/>**
