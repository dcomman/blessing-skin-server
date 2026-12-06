**简体中文** | [English](./README-en.md)

<h1 align="center">MCSS NEXT</h1>
<p align="center"><strong>向死而生 · 满血回归</strong></p>
<p align="center"><sub>Blessing Skin Server 6.0.3 衍生版 · Laravel 13 / PHP 8.3–8.5</sub></p>

<p align="center">
<a href="https://github.com/dcomman/blessing-skin-server/actions/workflows/CI.yml"><img alt="CI" src="https://img.shields.io/github/actions/workflow/status/dcomman/blessing-skin-server/CI.yml?branch=dev&style=flat-square"></a>
<a href="https://github.com/dcomman/blessing-skin-server/releases/latest"><img alt="Release" src="https://img.shields.io/github/v/release/dcomman/blessing-skin-server?style=flat-square"></a>
<a href="./LICENSE"><img alt="License" src="https://img.shields.io/badge/license-MIT-blue?style=flat-square"></a>
</p>

> **MCSS NEXT** 是 [Blessing Skin Server](https://github.com/bs-community/blessing-skin-server) **6.0.3** 的衍生版（fork）：保留上游 MIT 许可与版权署名，并在其上完成两项安全修复（[#685](https://github.com/bs-community/blessing-skin-server/pull/685) / [#676](https://github.com/bs-community/blessing-skin-server/pull/676)）与 **Laravel 13 / PHP 8.3–8.5** 升级。
>
> **从 6.0.x 升级前请先读 [UPGRADE-7.0.0.md](./UPGRADE-7.0.0.md)** —— 破坏性变更、迁移步骤与回滚方式都在那里。已在 7.x 上的站升级到 **7.2.6** 只需替换代码、清缓存并跑一次 `php artisan update`，见 [UPGRADE-7.2.6.md](./UPGRADE-7.2.6.md)。

优雅的开源 Minecraft 皮肤站，现在，回应您的等待。

Blessing Skin 是一款能让您上传、管理和分享您的 Minecraft 皮肤和披风的 Web 应用程序。与修改游戏材质包不同的是，所有人都能在游戏中看到各自的皮肤和披风（当然，前提是玩家们要使用同一个皮肤站）。

它是一个开源的 PHP 项目，这意味着您可以自由地在自己的服务器上部署它。

## 版本线

| 版本 | 框架 | PHP | 数据库 | 说明 |
|---|---|---|---|---|
| `6.0.3` | Laravel 10 | `^8.1` | MySQL / SQLite | 只含两项安全修复的止血版 |
| `7.0.0` | Laravel 13.44.1 | `^8.3` | MySQL 8.4 / SQLite | 首个 Laravel 13 版本，OAuth 客户端管理页失效（已在 7.0.1 修复） |
| **`7.0.1`** | **Laravel 13.44.1** | **`^8.3`** | MySQL 8.4 / SQLite | 修复 OAuth 客户端管理回归、全新安装建表冲突与旧客户端密钥校验 |
| `7.0.2` | Laravel 13.44.1 | `^8.3` | MySQL 8.4 / SQLite | 点赞计数钳到 0（MySQL 无符号列不再报 500）、`POST /oauth/clients` 回到 201、发布包补 `server.php` |
| `7.1.0` | Laravel 13.44.1 | `^8.3` | MySQL 8.4 / SQLite | 站点版本号归一到 7.1.0、OAuth 授权页恢复 i18n、语言包一致性守卫 |
| `7.2.0` | Laravel 13.44.1 | `^8.3` | MySQL 8.4 / SQLite | 国内人机验证五选一、插件 vendor 守卫与市场哈希指纹、皮肤库缩略图 500 修复 |
| `7.2.1` | Laravel 13.44.1 | `^8.3` | MySQL 8.4 / SQLite | 内置插件市场：39 个本地 zip，零外网安装 |
| `7.2.2` | Laravel 13.44.1 | `^8.3` | MySQL 8.4 / SQLite | 批量升级并实测第三方插件，市场收录 41 个 |
| `7.2.3` | Laravel 13.44.1 | `^8.3` | MySQL 8.4 / SQLite | 认证方式下拉联动、市场精简至 39、语言 12 种、首页内置底图 |
| `7.2.4` | Laravel 13.44.1 | `^8.3` | MySQL 8.4 / SQLite | 修复 OAuth 系列插件在 Laravel 13 下的启动错误、移除 usm-api 失效路由 |
| `7.2.5` | Laravel 13.44.1 | `^8.3` | MySQL 8.4 / SQLite | 材质五星评分（每人一票、可改分，新增 `texture_ratings` 表） |
| **`7.2.6`** | **Laravel 13.44.1** | **`^8.3`** | MySQL 8.4 / SQLite | **当前主线**：插件互斥双向化 + 管理数据关系字段、高清皮肤降采样（可配置）与 504 修复、检查更新链接指向本 fork |

> **更新检查**：本 fork 提供仓库内的 [`update.json`](./update.json)（`latest` = 7.2.6），不再依赖上游 Azure DevOps 清单。部署时把该文件放到站点 `public/` 目录，并在 `.env` 设置 `UPDATE_SOURCE=http://你的站点地址/update.json`，清缓存后后台更新检查即可识别最新版本。

## 特性

- 完整实现了一个皮肤站该有的功能
- 支持单用户多个角色
- 通过皮肤库来分享您的皮肤和披风
- 易于使用
  - 可视化的用户、角色、材质管理页面
  - 详细的站点配置页面
  - 多处 UI/UX 优化
- 安全
  - 支持多种安全密码 Hash 算法
  - 注册可要求 Email 验证
  - 防止恶意请求的积分系统
- 强大的可扩展性
  - 多种多样的插件
  - 支持与 Authme / Discuz 等程序的用户数据对接（插件）
  - 支持自定义 Yggdrasil API 外置登录系统（插件）

## 环境要求

- 一台支持 URL 重写的主机（Nginx 或 Apache），Web 根指向 `public/`
- **PHP ≥ 8.3**（`composer.json` 约束 `^8.3`；CI 实测 8.4 / 8.5）
- 必需扩展：`openssl`（≥ 1.1.1）、`pdo`、`mbstring`、`tokenizer`、`gd`、`xml`、`ctype`、`json`、`fileinfo`、`zip`、`imagick`
- 使用 MySQL 8.x 时另需 `pdo_mysql`
- 安装依赖时需要能访问 `github.com`（4 个依赖以 VCS 方式引入，见下文「与上游的已知差异」）

### PHP / php-fpm 配置建议（高清皮肤）

皮肤预览与头像由 `blessing/texture-renderer` 用纯 PHP 逐像素渲染。当前 `dev` 已加入渲染前降采样到 64px 的修复（**尚未发版**），但**历史升级站点仍可能残留高分辨率材质**，在 php-fpm 进程数偏小的主机上，列表页并发请求多个预览会占满 worker，导致页面返回 504 Gateway Timeout。建议按下列口径配置：

| 项 | 建议值 | 理由 |
|---|---|---|
| `max_execution_time`（php-fpm 池的 `php_admin_value[max_execution_time]`） | **≥ 60** | 原生尺寸皮肤约 2.5 s/张；留足冷缓存与慢盘余量，避免 30 s 直接截断 |
| `memory_limit` | **≥ 128M** | 渲染高分辨率源图实测峰值约 66 MB |
| `pm.max_children` | **≥ 20**（视内存调整，约 30–50 MB/进程） | 皮肤库列表一屏可能并发 6+ 个预览；默认 10 容易被占满并拖垮整站 |
| `pm.start_servers` | **≥ 4** | 避免冷启动排队 |
| `request_terminate_timeout` | **≥ 60** 或 `0` | 与 PHP 上限对齐；默认注释值在慢渲染时先于脚本超时切断 FastCGI |
| `opcache.enable=1` | 开启 | PHP 8.5 内置；减少重复编译开销 |
| 后台「启用预览缓存 / 启用头像缓存」 | 开启（默认已开） | 渲染结果缓存后命中约 0.1 s，显著降低并发压力 |
| 后台「缓存配置 → 渲染前缩小高清材质」 | 开启（默认已开） | 是否降采样由管理员决定：开启时渲染快、画质降；关闭则保留原图画质，但需自行承担下方配置下限 |

**画质与性能的取舍**：后台「缓存配置 → 渲染前缩小高清材质」（选项 `downscale_large_textures`）默认开启。关闭后渲染器使用原始尺寸，1024×512 材质实测单张约 40 s —— 只有在 php-fpm 进程数充足、且确认没有并发超时风险时才建议关闭。

> 以上为**建议下限**，不是硬门槛；小站点按默认 10 worker 也能跑，只是遇到 1024×512 材质且关闭降采样时更容易出现 504。出现超时先看 `storage/logs/laravel-*.log` 是否有 `Maximum execution time ... exceeded`，再看 Web 服务器 error log 的 `proxy_fcgi`/`AH01075` 条目。

## 安装

### 方式一：下载发布包（最简单）

1. 从 [Releases](https://github.com/dcomman/blessing-skin-server/releases) 下载 `mcss-next-7.0.1.zip`（**已含 `vendor/`**，无需再跑 composer）
2. 解压到站点目录，Web 根指向其中的 `public/`
3. 确保 `storage/` 与 `bootstrap/cache/` 对 Web 用户可写
4. 访问 `/setup` 完成安装

### 方式二：Docker

```bash
docker build -t mcss-next:7.0.1 .
docker run -d --name mcss-next -p 8080:80 -v mcss-storage:/app/storage mcss-next:7.0.1
```

- 基于 `php:8.5-apache`，已装 `gd` / `zip` / `imagick` / `pdo_mysql`；生产 `php.ini` 把错误写入容器日志（`/proc/self/fd/2`）而不是响应体
- 默认 SQLite（`/app/storage/database.db`）。要接 MySQL，改 `/app/storage/.env` 里的 `DB_CONNECTION` 等项后重启容器
- 用命名卷（如上）时，首次启动会把镜像内的 `storage/` 内容带进卷里；**不要直接挂空目录**，否则会丢掉 `.env`、插件目录与初始数据库
- 构建网络受限时可加 `--build-arg APT_MIRROR=mirrors.ustc.edu.cn`
- 起来后访问 `http://localhost:8080/setup`

### 方式三：源码构建

```bash
composer install --no-dev --optimize-autoloader
yarn install --frozen-lockfile
yarn build
cp resources/assets/src/images/bg.webp resources/assets/src/images/favicon.ico public/app/
```

（上面就是 CI 用的构建步骤；手工部署的完整流程见上游「手动构建」文档，注意那份文档针对 6.x。）

> **首页底图（T25 起）**：仓库自带 `public/images/bg.webp` 作为首页默认底图，`config/options.php` 的 `home_pic_url` 默认指向它，**不需要任何构建 / 复制步骤**。上面最后一行把 `bg.webp` 复制到 `public/app/` 只为兼容库里仍填着 `./app/bg.webp` 的老站点；新站点或后台已改过路径的站点可以忽略。要换底图：覆盖 `public/images/bg.webp`，或在「站点配置 → 首页背景图」填自己的 URL。

## 从 6.0.x 升级到 7.0.0

```bash
# 0) 备份数据库与整个站点目录（含 storage/）
# 1) 替换代码（git 拉取，或覆盖发布包，保留 storage/）
# 2) 安装依赖
composer install --no-dev --optimize-autoloader
# 3) 数据库迁移
php artisan migrate --force
# 4) 清缓存
php artisan config:clear && php artisan view:clear && php artisan route:clear
```

老库不会撞表：Passport 的 oauth 迁移文件名与 6.0.x 的迁移记录完全一致，Laravel 视为「已执行」直接跳过，实测输出 `Nothing to migrate`。7.0.1 把这组迁移的内容升级为 Passport 13 的结构（UUID 主键、`owner_type/owner_id`、`redirect_uris`、`grant_types`），文件名保持不变——老库不会重跑，全新安装则由它们建表。

**破坏性变更摘要**（完整版见 [UPGRADE-7.0.0.md](./UPGRADE-7.0.0.md)）：

| 项 | 变化 |
|---|---|
| PHP | `^8.1` → **`^8.3`** |
| Laravel | 10 → **13** |
| `/oauth/clients` | 7.0.0 中随 Passport 13 一并移除；**7.0.1 已由应用层补回**，站内 OAuth 应用管理恢复可用 |
| OAuth 授权页 | 改为项目自带视图，文案已接入 i18n（12 种语言） |
| 缓存前缀 | 新装默认 `mcss_next_cache_`；老站沿用旧 `.env` 则前缀不变，**不会掉缓存** |
| 图片处理 | `intervention/image` v2 → v4，已内置 `app/Services/ImageCompat.php` 适配层 |
| 依赖来源 | 4 个包改为 `dcomman` 下的 fork，`composer install` 需能访问 github.com |

### 从 7.0.0 升级到 7.0.1

```bash
# 1) 备份数据库与站点目录
# 2) 替换代码（保留 storage/ 与 .env）
# 3) 应用新迁移（会把 6.0.x 遗留的明文客户端密钥就地哈希，用户仍用原密钥）
php artisan migrate --force
php artisan config:clear && php artisan view:clear && php artisan route:clear
```

7.0.1 修的三件事（详见 [UPGRADE-7.0.1.md](./UPGRADE-7.0.1.md)）：

| 问题 | 修复 |
|---|---|
| `/user/oauth/manage` 页面壳能开、但列表/创建/改名/删除全 404（7.0.0 回归） | 应用层补回 `GET/POST/PUT/DELETE /oauth/clients`，复用 Passport 的 `ClientRepository`，只允许操作本人应用 |
| 全新安装 `php artisan passport:client` 报 `NOT NULL constraint failed: oauth_clients.id` | 应用自带的 oauth 迁移升级为 Passport 13 结构（UUID 主键），客户端 ID 类型改为运行时探测（新装 UUID / 旧站整型） |
| 6.0.x 升级站已有 OAuth 客户端换 token 失败 | Passport 13 改用 `Hash::check` 校验密钥，新增迁移把明文密钥就地哈希 |

## 与上游的已知差异

1. OAuth 授权页是自建视图（`resources/views/oauth/authorize.twig`），文案已全部走 `trans()` 并覆盖 12 种语言；其中 el_GR / it_IT / ko_KR / nl_NL / pt_PT 的部分 scope 描述仍是上游未翻译的英文原文
2. 页面 footer 的 “Powered by Blessing Skin Server” 保留（属上游署名；可用后台 `copyright_text` 改）
3. `/oauth/clients` 由应用层提供（7.0.1 起），Passport 13 自身不再注册该路由
4. 4 个依赖以 VCS 方式指向 fork：`laravel-search-string` / `filter` / `rejection` / `texture-renderer`；其中 `texture-renderer` 已用原生 GD 重写，不再依赖 intervention
5. 默认走 SQLite；MySQL 8.4 是另一种实测支持的选择（CI 双库各自通过）

## 文档

- [UPGRADE-7.0.0.md](./UPGRADE-7.0.0.md)：从 6.0.x 升级的步骤、破坏性变更、回滚
- [UPGRADE-7.0.1.md](./UPGRADE-7.0.1.md)：7.0.1 修了什么、怎么升级
- [English README](./README-en.md)
- 上游文档（[用户手册](https://blessing.netlify.app/)、[插件开发](https://bs-plugin.netlify.app/)）：面向 6.x，7.x 大体适用

## 报告问题

- 本 fork 特有的问题（升级、Docker、上述差异）→ [本仓库 Issues](https://github.com/dcomman/blessing-skin-server/issues)
- 上游通用问题 → [上游仓库 Issues](https://github.com/bs-community/blessing-skin-server/issues)

报告时请附上 `storage/logs/laravel.log` 的相关片段与服务器环境（PHP / 数据库版本）。

## 许可与署名

MIT License，Copyright (c) 2016-present The Blessing Skin Team。

本 fork 的修改同样以 MIT 发布，并保留上述版权与许可声明。
