<?php

declare(strict_types=1);

namespace Initearth\ThinkHtml\contract;

use Initearth\ThinkHtml\exception\GenerateException;

interface GeneratorInterface
{
    /**
     * 生成单个静态页面。
     *
     * @param array<string, mixed> $data
     *
     * @throws GenerateException
     */
    public function make(array $data): string;

    /**
     * @param array<string, mixed> $data
     *
     * @throws GenerateException
     */
    public function makeIndex(array $data): string;

    /**
     * @param array<string, mixed> $data
     *
     * @throws GenerateException
     */
    public function makeList(array $data): string;

    /**
     * @param array<string, mixed> $data
     *
     * @throws GenerateException
     */
    public function makeDetail(array $data): string;

    /**
     * @param array<string, mixed> $data
     *
     * @throws GenerateException
     */
    public function makeCustom(array $data): string;
}
