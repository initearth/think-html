<?php

declare(strict_types=1);

return [
    // 模板目录或模板文件；null 时自动探测项目 template 与包内 template
    'template_path'     => null,
    // 静态文件输出根目录；null 时使用项目 public 目录
    'output_path'       => null,
    // 未指定 template 且未命中 template_rules 时使用的模板
    'default_template'  => 'index',
    // 数据键 => 模板名的自动识别规则
    'template_rules'    => ['article' => 'detail', 'category' => 'list'],
    // 指定模板缺失时的回退候选；空数组表示严格模式
    'template_fallback' => ['default'],
    // 模板文件后缀
    'view_suffix'       => 'html',
    // 模板编译缓存目录；null 时使用项目 runtime/html
    'cache_path'        => null,
    // 写入策略：always / never / if_newer
    'overwrite'         => 'always',
    // 无扩展名 titleurl 补全的后缀
    'suffix'            => 'html',
    // 允许生成的静态文件扩展名
    'allowed_suffixes'  => ['html', 'htm', 'shtml'],
    // 输出编码；utf-8 时不转换
    'charset'           => 'utf-8',
    // 透传给 think\Template 的附加配置
    'template_config'   => [],
    // PSR-3 日志器，可选
    'logger'            => null,
];
