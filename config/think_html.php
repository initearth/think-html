<?php
// +----------------------------------------------------------------------
// | think_html 静态网站生成配置
// +----------------------------------------------------------------------

return [
    // 模板路径：null 时自动探测（项目根目录 template -> 包内 template）；
    // 也可填写模板目录或具体的模板文件，配置后不再自动回退到其他目录。
    'template_path' => null,

    // 静态文件输出根目录，null 时使用项目 public 目录
    'output_path' => null,

    // 未指定 template 且未命中 template_rules 时使用的模板
    'default_template' => 'index',

    // 数据键 => 模板名的自动识别规则
    'template_rules' => [
        'article'  => 'detail',
        'category' => 'list',
    ],

    // 指定模板找不到时的回退候选；[] 表示严格模式，直接抛出异常
    'template_fallback' => ['default'],

    // 模板文件后缀
    'view_suffix' => 'html',

    // 模板编译缓存目录，null 时使用项目 runtime/html
    'cache_path' => null,

    // 写入策略：always / never / if_newer（按模板文件修改时间判断）
    'overwrite' => 'always',

    // 无扩展名 titleurl 补全的后缀
    'suffix' => 'html',

    // 允许生成的静态文件扩展名
    'allowed_suffixes' => ['html', 'htm', 'shtml'],

    // 输出编码，utf-8 时不转换
    'charset' => 'utf-8',

    // 透传给 think\Template 的附加配置（如 tpl_cache、strip_space 等）
    'template_config' => [],

    // 生成时打印目标文件路径
    'debug' => false,
];
