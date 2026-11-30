# 内置插件市场（MCSS NEXT 7.2.2+）

本目录随发布包分发，让站点在没有外网或 cloudfront 被墙的环境下也能安装插件。

## 收录范围

从社区 registry 的 45 个插件中，按用户清单收录 **39 个**，并完成 7.x 适配改造：

- 版本约束统一改为 `^7.0.0`（fast-login 的 mojang-verification 约束同步改为 `^2.0`）
- 6 个自带框架 vendor 的包只剥除 `illuminate/*` / `symfony/*` / `laravel/framework/*`，保留插件自己的 SDK（Socialite、fideloper/proxy、predis、云存储 SDK 等）
- oauth 家族的 `laravel/socialite` 改名为 `mcss/socialite` 并同步改 composer autoload 路径，避免触发 vendor 闸
- 清理上游包中缺失的 composer `autoload_files` / `$files` 引用（polyfill、psr7 functions）
- `trust-proxies` 使用 Laravel 11 已删除的 `Request::HEADER_X_FORWARDED_ALL`，改为四个现行常量的位或
- 所有包的 sha256 已重算并写入 `resources/plugins/vendor-map.json`，vendor 标记清空（框架组件均已剥离）

**未收录**：fast-login（依赖链满足后仍导致全站 500）；用户原清单中 N 掉的 hello-dolly / hitokoto / pray-for-kyoto-animation；**yggdrasil-connect** / **fix-v4-update**（2026-11-30 用户先后确认已无用，从内置市场移除，其 zip 与 registry / vendor-map 条目一并删除）。

## 实测

41 个包曾全部在 wt-test（Laravel 13 + Passport 13）上逐插件安装、启用并跑首页 / 登录 / 皮肤库 / 后台冒烟；依赖型插件（single-player-limit、oauth、mojang-verification 链）单独按依赖顺序复测。yggdrasil-connect 与 fix-v4-update 于 2026-11-30 移除后当前收录 **39 个**。详细结果见 `notes\T20-插件批量升级与内置市场-20261129.md`。

## 版权

插件版权归各自作者所有，此处按原样分发并做最小兼容改造。部分上游包未附许可证文件，自行分发前请核对授权条款。

## 回退远端市场

`.env` 设置 `PLUGINS_BUNDLED_MARKET=false` 并 `php artisan config:clear` 可恢复社区 registry（此时下载仍走各包原始 `dist.url`，cloudfront 被墙时安装会失败）。
