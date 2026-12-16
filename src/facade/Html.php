<?php

declare(strict_types=1);

namespace Initearth\ThinkHtml\facade;

use Initearth\ThinkHtml\Generator;
use think\Facade;

/**
 * @method static string make(array $data)
 * @method static string makeIndex(array $data)
 * @method static string makeList(array $data)
 * @method static string makeDetail(array $data)
 * @method static string makeCustom(array $data)
 */
final class Html extends Facade
{
    protected static function getFacadeClass(): string
    {
        return Generator::class;
    }
}
