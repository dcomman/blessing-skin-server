<?php

namespace Tests;

use Illuminate\Support\Arr;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * zh_CN 是本站的主语言（config/app.php 的 locale），它的 key 必须与 en 完全对齐：
 * 少一个 key 会在页面上露出英文（fallback），多一个 key 则是没人引用的死条目。
 *
 * 其它语言（de_DE / ja_JP / zh_TW …）靠 en 兜底，暂不强制，留待社区翻译跟进。
 */
class LangKeyParityTest extends TestCase
{
    public function testZhCnCoversEveryEnglishKey()
    {
        $missing = array_values(array_diff($this->keys('en'), $this->keys('zh_CN')));

        $this->assertSame([], $missing, 'zh_CN 缺少这些 key：'.implode(', ', $missing));
    }

    public function testZhCnHasNoOrphanKeys()
    {
        $extra = array_values(array_diff($this->keys('zh_CN'), $this->keys('en')));

        $this->assertSame([], $extra, 'zh_CN 有 en 不存在的 key：'.implode(', ', $extra));
    }

    /**
     * 把某个 locale 下所有 yml 展平成 "group.a.b" 形式的叶子 key 列表。
     */
    protected function keys(string $locale): array
    {
        $keys = [];

        foreach (glob(__DIR__."/../resources/lang/$locale/*.yml") as $file) {
            $group = basename($file, '.yml');
            $data = Yaml::parseFile($file) ?? [];

            foreach (array_keys(Arr::dot($data)) as $key) {
                $keys[] = "$group.$key";
            }
        }

        sort($keys);

        return $keys;
    }
}
