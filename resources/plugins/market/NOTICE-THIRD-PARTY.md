# 第三方插件声明 / Third-Party Plugin Notice

> **适用范围**：本目录随 MCSS NEXT（Blessing Skin Server fork）发布包分发的全部 **39 个内置插件**。
> **适用版本**：7.2.6 及后续随包分发这些插件的版本。
> **生效日期**：2026-12-06。
> **说明**：本声明用于履行 MIT 许可证「版权声明与许可通知须包含在所有副本或实质性部分中」的义务，并说明本 fork 对这些插件所做的修改。

---

## 一、授权来源

本目录内 39 个插件的源代码均来自官方仓库：

- **仓库**：<https://github.com/bs-community/blessing-skin-plugins>
- **路径**：`plugins/<插件名>/`
- **仓库授权声明**（README 原文）：「Blessing Skin Plugins 这个 repository 用于存储适用于 Blessing Skin 的插件的源代码。**本仓库下所有插件源代码均采用 MIT 协议授权。**」
- **权利人**：The Blessing Skin Team（Copyright © 2016–present）
- **许可证**：MIT License（全文见本文第四节）

MIT 许可证允许使用、复制、修改、合并、发布、分发、再许可及出售软件副本，条件是在所有副本或实质性部分中保留上述版权声明与本许可通知。本声明即为此而设。

插件作者（依官方仓库 `package.json` / 收录清单）：GPlane、printempw、Little_Qiu、Big_Cake、Asnxthaony、hank9999、Honoka Tech LTD、Steven Qiu 等，版权归各原作者及 The Blessing Skin Team 所有。

---

## 二、本 fork 对插件所做的修改

以下 39 个插件的 zip 由官方插件仓库的构建产物（经 `bs-plugins.littleservice.cn` 镜像获取）改造而来，**并非原样分发**。改造内容如下（实施记录见 `notes\T20-插件批量升级与7.2.2-20261129.md`、`notes\T29-插件两项修复-20261201.md`）：

1. **依赖约束**：`package.json` 中 `require.blessing-skin-server` 统一改为 `^7.0.0`，以适配 7.x 主干。
2. **vendor 冲突组件剥离**：删除包内 `vendor/illuminate/*`、`vendor/symfony/*`、`vendor/laravel/framework/*`，避免与本项目的框架版本冲突；插件自身的 SDK（Socialite、fideloper/proxy、Predis、COS/OSS/Qiniu SDK 等）予以保留。
3. **oauth 家族命名空间改写**：`vendor/laravel/socialite` → `vendor/mcss/socialite`，并同步重写 composer autoload 路径（涉及 oauth、oauth-github、oauth-google、oauth-littleskin、oauth-microsoft-live 五个包）。
4. **autoload 修复**：清空 `autoload_files.php` 与 `autoload_static.php::$files` 中指向未打包文件的引用（polyfill-php72、guzzle psr7 functions 等）。
5. **trust-proxies**：将 Laravel 11 已删除的 `Request::HEADER_X_FORWARDED_ALL` 改为现行常量的位或（`FOR|HOST|PORT|PROTO = 30`）。
6. **plugin 修复（T29）**：oauth 家族五个包的 `SocialiteWasCalled::extendSocialite()` 改为闭包捕获 `$this` 并将 `buildProvider()` 公开，修复 Laravel 13 下闭包被 `bindCallbackToSelf()` 重绑导致的 500；`usm-api` 移除失效的 `textures/{hash}` 路由（上游原包即缺对应控制器）。
7. **i18n 改造（T41，2026-12-06）**：以下 5 个插件的部分硬编码文案改为多语言：`forum-integration`、`share-registration-link`、`textures-aliyun-oss`、`textures-qcloud-cos`、`textures-qiniu-storage`。新增 `lang/zh_CN/*.yml`（实值）与 `lang/en/*.yml`（占位）；视图与控制器改用 `trans('<namespace>::<file>.<key>')`，前端改用 `blessing.t('<name>.<key>')`。实施记录见 `notes\T41-插件i18n化改造清单-20261206.md` §六。

上述修改不改变插件的版权归属，修改后的版本同样按 MIT 许可证提供。各 zip 的 sha256 与 `registry_*.json` / `vendor-map.json` 中的指纹一致，可做完整性核对。

---

## 三、插件清单（39 个）

> 来源目录均为 `bs-community/blessing-skin-plugins` → `plugins/<名称>/`。
> 「含随包 SDK」指包内保留了第三方 SDK 及其自带许可证文件（见各 zip 内 `vendor/*/LICENSE*`）；这类文件属对应第三方库，按各库自身许可证授权。

| # | 插件名称 | 版本 | 作者（官方记录） | 随包 SDK |
|---:|---|---|---|---|
| 1 | `204-for-unexisted-players` | 0.1.4 | GPlane | — |
| 2 | `authme-integration` | 2.4.3 | printempw | — |
| 3 | `batch-import` | 4.1.2 | printempw | — |
| 4 | `config-generator` | 3.2.2 | printempw | — |
| 5 | `disable-registration` | 1.0.3 | GPlane | — |
| 6 | `embedded-comment` | 1.0.4 | GPlane | — |
| 7 | `eruda` | 1.0.1 | Little_Qiu | — |
| 8 | `forum-integration` | 4.1.1 | printempw | — |
| 9 | `google-adsense` | 0.0.1 | Big_Cake | —（包内自带 MIT LICENSE） |
| 10 | `gravatar` | 0.1.3 | GPlane | — |
| 11 | `gtag-js` | 0.1.2 | GPlane | — |
| 12 | `hide-advanced-menu` | 1.0.1 | GPlane | — |
| 13 | `insane-profile-cache` | 4.0.3 | printempw | — |
| 14 | `insider` | 1.0.2 | GPlane | — |
| 15 | `invitation-codes` | 3.1.2 | printempw | — |
| 16 | `legacy-api` | 1.1.3 | GPlane | — |
| 17 | `mojang-verification` | 2.0.0 | GPlane | — |
| 18 | `oauth` | 1.0.6 | GPlane | Socialite 等 |
| 19 | `oauth-github` | 0.2.5 | GPlane | Socialite 等 |
| 20 | `oauth-google` | 0.1.5 | GPlane | Socialite / php-cors 等 |
| 21 | `oauth-littleskin` | 0.2.6 | Asnxthaony | Socialite 等 |
| 22 | `oauth-microsoft-live` | 0.2.6 | GPlane | Socialite 等 |
| 23 | `password-algorithm-transition` | 2.2.1 | GPlane | — |
| 24 | `predis` | 1.0.1 | GPlane | Predis |
| 25 | `purge-azure-global-cdn` | 1.1.2 | Honoka Tech LTD | — |
| 26 | `refresh-ali-cdn` | 1.0.1 | hank9999 | — |
| 27 | `refresh-qcloud-cdn` | 2.1.3 | GPlane | — |
| 28 | `remote-addr` | 0.1.1 | GPlane | — |
| 29 | `restricted-email-domains` | 0.3.0 | GPlane | — |
| 30 | `share-registration-link` | 2.0.2 | GPlane | — |
| 31 | `single-player-limit` | 3.0.4 | GPlane | — |
| 32 | `texture-description` | 1.3.2 | Steven Qiu & GPlane | — |
| 33 | `texture-type-cast` | 0.4.0 | GPlane | — |
| 34 | `textures-aliyun-oss` | 2.0.6 | printempw | Aliyun OSS SDK |
| 35 | `textures-qcloud-cos` | 2.0.5 | printempw | QCloud COS SDK / Guzzle |
| 36 | `textures-qiniu-storage` | 2.0.5 | printempw | Qiniu PHP SDK |
| 37 | `trust-proxies` | 0.1.3 | GPlane | fideloper/proxy |
| 38 | `usm-api` | 1.2.3 | GPlane | — |
| 39 | `yggdrasil-api` | 5.2.1 | printempw | — |

> 注：`fast-login`、`yggdrasil-connect`、`fix-v4-update` 曾出现在早期收录清单或历史版本中，均已不收录 / 已移除，不在本声明范围。`hello-dolly`、`hitokoto`、`pray-for-kyoto-animation` 从未收录。

---

## 四、MIT License（原文）

```
MIT License

Copyright (c) 2016-present The Blessing Skin Team

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

---

## 五、核对与追溯

- 本声明的插件清单与版本、作者信息取自 39 个 zip 内 `package.json` 实测（2026-12-06），并与 `registry_zh_CN.json` / `registry_en.json` / `vendor-map.json` 及官方仓库 `plugins/` 目录交叉核对一致。
- 授权依据与证据链见 `notes\T40-第三方插件再分发版权核对-20261206.md`。
- 如对某个插件的授权有疑问，请以官方仓库对应插件目录的 LICENSE / README 为准；如发现遗漏或错误，欢迎反馈以便更正。

---

**本声明随 MCSS NEXT 发布包一并分发。插件版权归原作者及 The Blessing Skin Team 所有；本 fork 的修改部分同样按 MIT 提供。**
