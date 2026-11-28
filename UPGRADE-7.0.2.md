# 升级到 7.0.2（MCSS NEXT）

> 适用：**7.0.0 / 7.0.1 → 7.0.2**。仍在 6.0.x 的站请先读 [UPGRADE-7.0.0.md](./UPGRADE-7.0.0.md)，再按 [UPGRADE-7.0.1.md](./UPGRADE-7.0.1.md) 补一步。
> 7.0.2 只修缺陷与构建问题，**没有新功能、没有数据库变更、没有配置项改名**。

## 1. 修了什么

| # | 症状 | 根因 | 修复 |
|---|---|---|---|
| 1 | 删除衣柜物品时偶发 500，MySQL 上日志为 `Out of range value for column 'likes'` | `likes` 是无符号列，`ClosetController::remove()` 直接递减；计数器已经是 0 时写入 -1，MySQL 严格模式中止整个请求 | 递减后把下限钳到 0 |
| 2 | 创建 OAuth 应用返回 **200**（6.0.3 是 201） | 7.0.1 补回端点时沿用了 `response()->json()` 的默认状态码 | 改为 `201 Created` |
| 3 | 解包发布包后执行 `php -S 0.0.0.0:8080 -t public server.php` 报找不到 `server.php` | 打包清单遗漏该文件（7.0.0 与 7.0.1 都没有） | 清单补上，并在 CI 里断言包内确实存在 |

## 2. 升级步骤

```bash
# 0) 备份数据库与站点目录（含 storage/）
# 1) 替换代码（git 拉取 7.0.2，或覆盖发布包；保留 storage/ 与 .env）
# 2) 依赖：发布包已含 vendor/；从 git 升级则执行
composer install --no-dev --optimize-autoloader
# 3) 数据库：本版没有迁移，跳过
# 4) 清缓存
php artisan config:clear && php artisan view:clear && php artisan route:clear
```

## 3. 数据库变更

**没有。** 7.0.2 不含任何迁移，已有站执行 `php artisan migrate` 会得到 `Nothing to migrate`。

## 4. 行为变化

| 项 | 7.0.1 | 7.0.2 |
|---|---|---|
| `POST /oauth/clients` 状态码 | 200 | **201 Created**（与 6.0.3 一致） |
| 删除衣柜物品（计数器已为 0） | MySQL 上请求 500 | 计数器停在 0，正常返回 |
| 发布包内容 | 无 `server.php` | 含 `server.php` |

> 状态码从 200 改 201 只影响**自己写脚本调这个接口**的场景。站内 React 管理页不校验状态码，前端无需改动。

## 5. 升级后自检（1 分钟）

1. 新建一个 OAuth 应用，在网络面板确认 `POST /oauth/clients` 返回 **201**，且响应里 `secret` 有值。
2. 把一个皮肤加入衣柜后再删除，确认返回 JSON 里 `code: 0`，页面没有 500。
3. 若用发布包部署：确认解包目录里存在 `server.php`。

## 6. 构建侧（只影响自行编译的人）

| 项 | 变化 |
|---|---|
| fork 依赖 | `blessing/filter`、`blessing/rejection`、`lorisleiva/laravel-search-string` 由 `dev-master` / `dev-main` 改为**固定 commit**（值见 `composer.json`），`composer update` 不再跟随 fork 的默认分支 |
| CI 触发 | 新增 `release/**`，发布分支也会跑完整矩阵 |
| CI 断言 | Snapshot Build 会检查归档里含 `server.php` |
| 工作流 | 删除已停用的 `Telegram.yml`（fork 无 bot token，只会失败） |

> **这 4 个 fork 目前不能换回上游**：`bs-community/filter` 与 `bs-community/rejection` 最新只支持到 Laravel 11（2025-06-29），`bs-community/texture-renderer` 自 2021 年后未更新，`lorisleiva/laravel-search-string` 停在 v1.3.0（仅 Laravel 9/10）。上游一旦跟进，可按 `composer.json` 里的 `repositories` 逐条回切。

## 7. 回滚

7.0.2 **没有迁移**，回滚只需换回 7.0.1 的代码，数据库无需处理。
