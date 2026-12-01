<?php

namespace Tests;

use FilesystemIterator;
use Illuminate\Support\Arr;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Yaml\Yaml;

/**
 * 前端 t('...') 的文案只认 resources/lang/<locale>/front-end.yml
 * （由 App\Services\Translations\JavaScript 编译成 public/lang/<locale>.js）。
 * 把 key 写进 skinlib.yml、admin.yml 这类服务端语言文件时，服务器端 trans() 能找到，
 * 但页面会原样显示 key 本身——T33 的评分文案就踩过这个坑。
 *
 * 这个测试把前端源码里的字面量 key 与 front-end.yml 对齐，防止再犯。
 */
class FrontEndTranslationTest extends TestCase
{
    public function testEveryLiteralKeyUsedInFrontEndHasTranslation()
    {
        $available = array_keys(Arr::dot(
            Yaml::parseFile(__DIR__.'/../resources/lang/zh_CN/front-end.yml') ?? []
        ));

        $missing = [];

        foreach ($this->sources() as $file) {
            preg_match_all("/\bt\(\s*['\"]([A-Za-z0-9_.\-]+)['\"]/", file_get_contents($file), $matches);

            foreach (array_unique($matches[1]) as $key) {
                if (!in_array($key, $available, true)) {
                    $missing[] = $key;
                }
            }
        }

        $missing = array_values(array_unique($missing));
        sort($missing);

        $this->assertSame([], $missing, '前端缺少这些文案：'.implode(', ', $missing));
    }

    /**
     * @return string[]
     */
    protected function sources(): array
    {
        $files = [];
        $root = __DIR__.'/../resources/assets/src';

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (preg_match('/\.tsx?$/', $file->getFilename())) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
