<?php

namespace Tests;

/**
 * 站点版本号的单一来源是 config/app.php，页面（页脚、关于、安装向导、管理面板、
 * 插件上报）全部读 config('app.version')。此前它一直停在上游基线 6.0.2，
 * 导致 7.0.x 的站也对外宣称 6.0.2。这里加一道护栏，避免再漏改。
 */
class VersionTest extends TestCase
{
    public function testApplicationVersionIsConsistent()
    {
        $version = config('app.version');
        $package = json_decode(file_get_contents(base_path('package.json')), true);

        // 预发布版本（tag 形如 7.3.0-rc.1）允许带 -rc.N 后缀，正式版必须是纯 X.Y.Z。
        $this->assertMatchesRegularExpression(
            '/^\d+\.\d+\.\d+(-rc\.\d+)?$/',
            $version,
            'config/app.php 的 version 必须是 X.Y.Z，预发布可带 -rc.N'
        );

        $this->assertSame(
            $package['version'],
            $version,
            'package.json 的 version 必须与 config/app.php 一致'
        );

        $this->assertGreaterThanOrEqual(
            7,
            (int) explode('.', $version)[0],
            '版本号不得回落到上游 6.x 基线'
        );
    }
}
