# think-html

基于 ThinkPHP 8 的静态网站生成器。读取模板目录或模板文件，结合页面数据渲染，生成静态 HTML 文件。

通过 `Generator` 提供通用 `make()` 以及首页、列表、内容、自定义四类生成接口，用法见下方「快速开始」。

## 环境要求

- PHP >= 8.3
- ThinkPHP 8
- `topthink/think-view` ^2.0（由 ThinkPHP 8 项目提供，本包不会随包自动安装）

## 安装

```bash
composer require initearth/think-html
```

本包不声明模板引擎的运行时依赖，安装时不会自动拉取 `topthink/think-view`。ThinkPHP 8 项目默认已内置该视图包；若项目中不存在，请先执行：

```bash
composer require topthink/think-view
```

包通过 `composer.json` 的 `extra.think.services` 自动注册服务。若未生效，执行：

```bash
php think service:discover
```

## 配置

配置文件为 `config/think_html.php`，对应配置键 `think_html`。包内默认值如下：

```php
return [
    'template_path'     => null,                                  // 模板目录或模板文件，null 时自动探测
    'output_path'       => null,                                  // 输出根目录，null 时使用项目 public
    'default_template'  => 'index',                               // 未指定模板且未命中规则时使用
    'template_rules'    => ['article' => 'detail', 'category' => 'list'],
    'template_fallback' => ['default'],                           // 模板缺失时的回退候选，[] 为严格模式
    'view_suffix'       => 'html',
    'cache_path'        => null,                                  // 模板编译缓存目录
    'overwrite'         => 'always',                              // always / never / if_newer
    'suffix'            => 'html',                                // 无扩展名 titleurl 补全的后缀
    'allowed_suffixes'  => ['html', 'htm', 'shtml'],
    'charset'           => 'utf-8',
    'template_config'   => [],                                    // 透传给 think\Template 的附加配置
    'debug'             => false,
];
```

| 配置项 | 默认值 | 说明 |
| --- | --- | --- |
| `template_path` | `null` | 模板路径；配置后不再自动回退到其他目录 |
| `output_path` | `null` | 静态文件输出根目录，默认为项目 `public` |
| `default_template` | `index` | 未指定模板时的默认模板 |
| `template_rules` | `article→detail, category→list` | 数据键到模板名的自动识别规则 |
| `template_fallback` | `['default']` | 指定模板缺失时的回退候选 |
| `overwrite` | `always` | `never` 保留现有文件；`if_newer` 仅在模板更新时重新生成 |
| `allowed_suffixes` | `html, htm, shtml` | 允许生成的扩展名，防止生成可执行脚本 |
| `charset` | `utf-8` | 非 UTF-8 需要 mbstring 扩展，并会同步改写 meta 声明 |

模板分隔符（`tpl_begin` 等）仍由生成器内置默认值提供，可通过 `template_config` 传入。

服务注册后可通过 `app('think_html')` 或 `app(Generator::class)` 获取同一个生成器实例。

## 快速开始

```php
use Initearth\ThinkHtml\Generator;

$data = [
    'site_id'  => '10001',
    'titleurl' => '/article/123.html',
    'template' => 'detail',
];

$file = app(Generator::class)->make($data);
```

生成结果：`public/10001/article/123.html`

### 数据字段

| 字段 | 说明 |
| --- | --- |
| `site_id` | 站点根目录，生成文件位于 `public/{site_id}/` 下；仅允许字母、数字、下划线和短横线，非法值会抛异常 |
| `titleurl` | 站内路径或 http(s) URL；空值输出 `index.html`，以 `/` 结尾输出 `index.html`；仅允许 `html/htm/shtml` 扩展名，非法输入会抛异常 |
| `template` | 模板名称，对应模板目录下的 `{template}.html`；支持子目录，禁止 `..` 穿越；省略时按规则识别 |
| `data` | 保留字段，由生成器注入为完整数据，调用方不可传入 |
| 其他字段 | 全部平铺在 `$data` 顶层，直接作为模板变量使用 |

完整示例：

```php
$data = [
    'site_id'          => '10001',
    'titleurl'         => '/article/123.html',
    'template'         => 'detail',
    'title'            => '文章标题',
    'page_title'       => '文章标题',
    'page_keywords'    => '关键词',
    'page_description' => '文章摘要',
    'author'           => '作者',
    'published_text'   => '2026-11-07',
    'content_html'     => '<p>正文</p>',
];
```

### 生成器

```php
use Initearth\ThinkHtml\Generator;

$generator = app(Generator::class);
$file      = $generator->make($data);
```

### 四类页面接口

除通用 `make()` 外，生成器提供四个语义接口，分别固定默认模板；调用方显式传入 `template` 时以传入值为准。

| 接口 | 默认模板 | 说明 |
| --- | --- | --- |
| `makeIndex($data)` | `index` | 首页 |
| `makeList($data)` | `list` | 列表页；未传 `pagination` 时补 `page=1, pages=1` |
| `makeDetail($data)` | `detail` | 内容页 |
| `makeCustom($data)` | 无 | 自定义页面，必须传 `template` |

```php
use Initearth\ThinkHtml\Generator;

$generator = app(Generator::class);

$generator->makeIndex([
    'site_id'  => '10001',
    'titleurl' => '/',
]);

$generator->makeList([
    'site_id'    => '10001',
    'titleurl'   => '/news/',
    'articles'   => $articles,
    'pagination' => ['page' => 1, 'pages' => 3, 'prev' => '', 'next' => '/news/2.html'],
]);

$generator->makeDetail([
    'site_id'      => '10001',
    'titleurl'     => '/article/123.html',
    'title'        => '文章标题',
    'content_html' => '<p>正文</p>',
]);

$generator->makeCustom([
    'site_id'  => '10001',
    'titleurl' => '/about',
    'template' => 'about',
]);
```

四个接口内部都调用同一个 `make()`，路径规则、安全校验和写入策略完全一致。列表页分页数据仍需调用方提供，详见下方“列表页分页”。

## 输出路径规则

输出路径为：`输出目录 / site_id / titleurl`。

| site_id | titleurl | 实际输出 |
| --- | --- | --- |
| `10001` | `index.html` | `10001/index.html` |
| `10001` | `/news/` | `10001/news/index.html` |
| `10001` | `/article/123.html` | `10001/article/123.html` |
| `10001` | `/about` | `10001/about.html` |

写入策略由 `overwrite` 控制：

- `always`：每次重新生成（默认）；
- `never`：目标文件已存在时跳过生成；
- `if_newer`：模板目录中任意 `*.html` 比目标文件新时才重新生成。

生成过程先写同目录临时文件再重命名，避免产出半截页面。`if_newer` 只依据模板文件修改时间，数据变更不会触发重新生成。

### 列表页分页

分页数据由调用方计算并传入，生成器只负责渲染。`pagination` 常用字段为 `page`、`pages`、`prev`、`next`，在 `list.html` 中可直接访问：

```html
{volist name="articles" id="a"}
    <li><a href="{$a.url}">{$a.title}</a></li>
{/volist}

{if condition="$pagination.pages > 1"}
<div class="pagination">
    {if condition="$pagination.prev != ''"}<a href="{$pagination.prev}">上一页</a>{/if}
    {if condition="$pagination.next != ''"}<a href="{$pagination.next}">下一页</a>{/if}
</div>
{/if}
```

逐页生成时，第 1 页用 `/news/`，后续用 `/news/{n}.html`，分页链接保持同样路径规则：

```php
use Initearth\ThinkHtml\Generator;

$generator = app(Generator::class);
$total     = 57;
$perPage   = 10;
$pages     = (int) ceil($total / $perPage);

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

注意 `titleurl` 会剥离查询串，静态分页不要使用 `?page=2` 形式。

## 模板选择

1. `$data['template']` 显式指定（推荐），如 `index`、`list`、`detail`；
2. 未指定时，按 `template_rules` 顺序匹配数据键，默认 `article→detail`、`category→list`；
3. 仍未命中时使用 `default_template`（默认 `index`）。

「选择」和「回退」是两步：选定模板不存在时，只按 `template_fallback` 列出的候选回退，默认仅 `default.html`，不再静默回退到 `index.html`。设置 `template_fallback => []` 可改为严格模式，模板缺失直接抛出异常。

## 模板目录

模板目录下直接存放模板文件：

```text
template/
├── default.html          # 默认模板，找不到 index/list/detail 时回退
├── index.html            # 可选，首页
├── list.html             # 可选，列表页
└── detail.html           # 可选，详情页
```

包内只自带 `default.html`，项目没有模板时直接使用它。需要按页面类型渲染时，在项目根目录创建 `template` 并添加 `index.html`、`list.html`、`detail.html` 即可。

`template_path` 两种写法均可：

```php
'template_path' => base_path('template'),                 // 模板目录
'template_path' => base_path('template/default.html'),    // 模板文件
```

未配置 `template_path` 时，自动探测优先级为：项目根目录 `template` → 当前工作目录 `template` → 包内 `template`。

显式配置 `template_path` 后只在该目录（或该文件）中查找；找不到可用模板会抛出异常，不会静默使用包内默认模板。

## 模板变量

模板中可直接使用 `data` 以及传入数据的全部键，字段平铺在顶层（`data` 为保留字段，调用方不可占用）：

- 通用：`data`（页面数据原样）
- 页面字段：`title`、`page_title`、`page_keywords`、`page_description`、`content_html` 等
- 首页 `index`：`name`、`title`、`categories`、`articles`
- 列表页 `list`：`page_title`、`name`、`articles`、`pagination`
- 详情页 `detail`：`title`、`page_title`、`author`、`published_text`、`content_html`

模板采用 ThinkPHP 模板语法，普通变量默认经过 `htmlentities` 转义；需要输出原始 HTML 时使用 `|raw` 过滤器。

## 自测

```bash
composer test
```

脚本位于 `tests/verify.php`。

## ThinkPHP-PanGu - 盘古ThinkPHP开源索引!
面向 ThinkPHP 的开源工程索引：组件、框架、服务与发布工具，按能力组织，持续整理。
仓库地址：**<https://github.com/initearth/ThinkPHP-PanGu/>**
在线站点：**<https://initearth.github.io/ThinkPHP-PanGu/>**
