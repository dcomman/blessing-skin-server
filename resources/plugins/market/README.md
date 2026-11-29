# 内置插件市场（MCSS NEXT 7.2.1+）

本目录随发布包一起分发，让站点在没有外网（或 cloudfront 被墙）的环境下也能安装经过实测的插件。

## 收录范围

只收录 T11 实测在 Laravel 13 + Passport 13 上**完全兼容**的三个插件：

| 插件 | 版本 | 作者 | sha256 | 来源 |
|---|---|---|---|---|
| eruda | 1.0.1 | Little_Qiu | `b7eb6bd4…` | `https://bs-plugins.littleservice.cn/eruda_1.0.1.zip` |
| yggdrasil-api | 5.2.1 | printempw | `3be3f8ab…` | `https://bs-plugins.littleservice.cn/yggdrasil-api_5.2.1.zip` |
| yggdrasil-connect | 6.2.0 | LittleSkin | `977fd490…` | `https://bs-plugins.littleservice.cn/yggdrasil-connect_6.2.0.zip` |

完整 sha256 与 `resources/plugins/vendor-map.json` 中的记录一致，且三个包的 `vendor` 均为空（不含框架组件）。

- `registry_zh_CN.json` / `registry_en.json`：从社区 registry 原样摘取的这三条元数据（保留作者、描述、依赖与原始 dist 信息）
- `*.zip`：从镜像下载的原版包，未做任何修改

## 版权

插件版权归各自作者所有，此处仅按原样分发。除 `yggdrasil-connect` 包内自带 `LICENSE` 外，上游包未附明确许可证文件；如需自行分发，请自行核对各插件的授权条款。

## 更新方式

1. 从镜像下载 `{name}_{version}.zip` 到本目录；
2. 用 `sha256sum` 核对 `resources/plugins/vendor-map.json` 中对应记录；
3. 在两份 registry JSON 中添加/更新条目；
4. 运行 `php artisan plugin:generate-vendor-map --mirror-base=https://bs-plugins.littleservice.cn` 刷新地图；
5. 在后台「插件市场」页实测安装，确认页面显示新版本且能正常启用。

运行时的内置市场由 `config/plugins.php` 的 `bundled_market` 开关控制；设为 `false` 可恢复使用远端 registry。
