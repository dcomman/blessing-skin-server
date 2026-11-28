# 升级到 7.0.0（MCSS NEXT）

> 适用：6.0.2 / 6.0.3 → 7.0.0。7.0.0 = Blessing Skin Server 6.0.3 + 安全修复（#685 / #676）+ Laravel 10 → 13。
> 本文只写「升级要做什么、会看到什么变化」，完整实施过程与验证证据见仓库之外的内部记录。

## 1. 环境要求

| 项 | 6.0.x | 7.0.0 |
|---|---|---|
| PHP | ^8.1 | **^8.3**（推荐 8.5；8.4 已验证） |
| Laravel | 10.x | **13.x** |
| Composer | 2.x | 2.x（2.11 已验证） |
| 必需扩展 | gd / zip / mbstring / dom / fileinfo … | 同左；`ext-imagick` 仍为必需项（声明在 `composer.json`） |

PHP 8.2 及以下**不能**运行 7.0.0。

## 2. 升级步骤

```bash
# 0) 备份数据库与整个站点目录（含 storage/）
# 1) 替换代码（git 或覆盖发布包）
# 2) 安装依赖
composer install --no-dev --optimize-autoloader
# 3) 数据库迁移
php artisan migrate --force
# 4) 清缓存
php artisan config:clear && php artisan view:clear && php artisan route:clear
# 5) 检查 storage/ 与 bootstrap/cache/ 对 Web 用户可写
```

## 3. 数据库迁移：不会撞表

- 7.0.0 **没有新增业务表**，一律是既有表结构的延续。
- Passport 的 5 个 oauth 迁移在 6.0.x 里由 `laravel/passport` 的 `loadMigrationsFrom()` **自动加载**，迁移记录里写的就是
  `2016_06_01_000001_create_oauth_auth_codes_table` 等文件名；7.0.0 把这些文件发布到 `database/migrations/`，**文件名完全一致**，
  因此老库上执行 `php artisan migrate` 的结果是 `Nothing to migrate`，不会重建表。
- 全新安装时（先跑 Passport 的 5 个迁移，再跑 `2020_06_26_090510_add_o_auth_provider_field`）由该文件里的
  `Schema::hasTable('oauth_clients')` 守卫兜住，不会因表已存在而失败。
- 已实测：6.0.3 建的库直接给 7.0.0 用，`migrate` 零待执行、零报错，`Option` 服务可正常读出全部站点配置。

## 4. 缓存前缀（重要，但不是故障）

6.0.x 的缓存前缀由站点名派生：`Str::slug(APP_NAME).'_cache_'`，默认即 `blessing_skin_cache_`。

7.0.0 在 `.env.example` 里把它**显式固定**为 `CACHE_PREFIX=mcss_next_cache_`，与站名解耦。三种情形：

| 情形 | 结果 |
|---|---|
| 沿用旧 `.env`（没有 `CACHE_PREFIX`，也没有改 `APP_NAME`） | 前缀仍为 `blessing_skin_cache_`，**缓存不受影响** |
| 按新 `.env.example` 新增 `CACHE_PREFIX=mcss_next_cache_` | 前缀变化一次，首次访问重建缓存（预期行为，不是故障） |
| 同时改了 `APP_NAME` 但没设 `CACHE_PREFIX` | 前缀随站名变化，同样只影响首次访问 |

Redis 用 `REDIS_PREFIX`，规则相同。

## 5. 行为与 API 变化

- **Passport 11 → 13**：scope 中间件类改名（`CheckForAnyScope` → `CheckTokenForAnyScope`，`CheckScopes` → `CheckToken`），
  项目内 `app/Http/Kernel.php` 已改；`/oauth/clients` 路由被上游移除（**7.0.1 已由应用层补回**，站内 OAuth 应用管理恢复可用）。
- **intervention/image 2 → 4**：项目内 6 处调用已通过 `app/Services/ImageCompat.php` 适配。
  **插件**若直接使用 `Image::make()` / `ImageManagerStatic` / `->response()`，需改为 v4 API。
- **Carbon 2 → 3**：`diffIn*` 系列返回值语义收紧（本项目的两处比较不受影响）。
- **移除 `doctrine/dbal`**：迁移里不再需要它；插件若依赖需自行引入。
- **debugbar 4**：命名空间变为 `Fruitcake\LaravelDebugbar`（仅开发依赖）。
- 品牌名默认值改为 `MCSS NEXT`；页面标题等读取 `config('app.name')` 的位置会随之变化。

## 6. 依赖来源（4 个 fork）

以下包上游约束停在 Laravel 10/11，7.0.0 使用 `dcomman` 名下 fork（保留原 namespace、仅放宽 `illuminate/*` 约束），
通过 `composer.json` 的 `repositories` 以 VCS 方式引入：

| 包 | 分支 |
|---|---|
| `lorisleiva/laravel-search-string` | `dev-main` |
| `blessing/filter` | `dev-master` |
| `blessing/rejection` | `dev-master` |
| `blessing/texture-renderer` | `dev-master` |

`symfony/yaml` 不需要 fork，直接把约束从 `^5` 提到 `^7`。

## 7. Docker

```bash
docker build -t mcss-next:7.0.0 .
docker run -d --name mcss -p 8080:80 -v mcss-storage:/app/storage mcss-next:7.0.0
```

镜像基于 `php:8.5-apache`，构建阶段用 `composer:2` 与 `node:22-alpine`；首次启动自动用 SQLite，
数据落在宿主机卷 `/app/storage` 上。生产环境建议改 `storage/.env` 指向 MySQL。

## 8. 回滚

7.0.0 没有新增业务表，回滚只需：

```bash
# 恢复 6.0.3 代码与 storage/
composer install --no-dev --optimize-autoloader
php artisan config:clear
```

若曾用 7.0.0 写入过数据，注意 6.0.3 不认识 v4 图片适配层产生的缓存文件（`storage/insane-profile-cache` 等），清掉即可。

## 9. 许可

MIT。上游版权归 The Blessing Skin Team（`LICENSE` 原样保留）；本 fork 的改动同样以 MIT 发布。
