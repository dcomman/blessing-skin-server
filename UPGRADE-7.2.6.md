# 升级到 7.2.6（MCSS NEXT）

> 适用：**7.2.5 → 7.2.6**。仍在 7.2.4 或更早的站，请先按对应升级说明逐级升级。
> 本版**没有新增数据库迁移**，也不改变配置结构；只需替换代码、清缓存并跑一次 `php artisan update`。

本版包含三类改动：插件关系表达、高清皮肤预览的 504 修复、检查更新链接纠正。

## 1. 插件互斥改为双向

`PluginManager::getConflicts()` 现在除了检查本插件声明的 `enchants.conflicts`，还会检查**已启用插件是否声明与本插件冲突**（按候选版本做 `Semver` 匹配）。因此 A 声明与 B 互斥时，「先启 B 再启 A」和「先启 A 再启 B」都会被拦截；此前只有前者会被拦。

- 对现有站点：**无需手工处理**。若已有站点同时启用了互相声明冲突的插件，下次 `php artisan update` 扫描时会按新规则自动禁用其中一个。
- 启用了此类插件的站，升级后请到「插件管理」确认启用状态符合预期。

## 2. 插件管理数据新增关系字段（只读）

`/admin/plugins/data` 增加 `conflicts` / `provides` / `replaces` 三个只读字段，管理卡片以徽章 + tooltip 展示具体内容。仅为展示，不新增按钮、弹窗或 dry-run。当前内置 39 个插件均未声明这些字段，因此默认看不到徽章。

## 3. 高清皮肤预览 504 修复

**症状**：1024×512 等高清皮肤在皮肤库列表并发预览时，单张渲染约 40 s，占满 php-fpm worker，导致预览图与详情页返回 504 Gateway Timeout。从 6.0.2 升级、保留了高清材质的站点最易遇到。

**修复**：渲染前把源图降采样到 64px，单张渲染降到约 2.5 s；并新增管理员开关 **`downscale_large_textures`**（后台「缓存配置 → 渲染前缩小高清材质」），**默认开启**。

| 开关 | 行为 |
|---|---|
| 开启（默认） | 渲染快；预览图细节降低，但显示尺寸（150px 高）下不可见 |
| 关闭 | 保留原图画质；1024×512 单张约 40 s，需确保 php-fpm 池足够大 |

**建议配置**（详见 README「PHP / php-fpm 配置建议（高清皮肤）」）：`max_execution_time` ≥ 60、`memory_limit` ≥ 128M、`pm.max_children` ≥ 20、`pm.start_servers` ≥ 4、`request_terminate_timeout` ≥ 60 或 0、开启 opcache、开启预览/头像缓存。

## 4. 检查更新链接

后台「检查更新」页的两条外链改为指向本 fork：`dcomman/blessing-skin-server/releases` 与仓库 README 的「更新检查」段落，不再指向上游 `bs-community` 与 `blessing.netlify.com`。

## 5. 升级步骤

```bash
# 1) 备份数据库与 .env，以及整个站点目录（含 storage/）
# 2) 解压 7.2.6 发布包覆盖代码，保留 .env / storage/ / plugins/
php artisan config:clear && php artisan view:clear && php artisan route:clear && php artisan cache:clear
php artisan update
```

发布的 `update.json` 已将 `latest` 更新为 **7.2.6**。已按 T32 配置自有更新清单的站点，需把新 `update.json` 覆盖到 `public/update.json`（路径不变），后台更新检查即可提示新版本。

## 6. 验证要点

- 页脚 / 后台「关于」版本号为 **7.2.6**
- `/skinlib` 列表预览正常加载；有 1024×512 材质的站，预览不再 504
- 后台「缓存配置」可见「渲染前缩小高清材质」开关，默认勾选
- 后台「插件管理」卡片可显示关系徽章（有插件声明时）
- 后台「检查更新」链接指向本 fork 仓库
- `/`、`/skinlib`、`/admin` 均 200，`storage/logs/laravel.log` 无新增错误

## 7. 回退

用 7.2.5 发布包覆盖即可。本版没有新增表或字段，`downscale_large_textures` 在 7.2.5 中不会被读取（忽略即可）；若已把 `update.json` 覆盖到 `public/`，回退时一并还原为 7.2.5 清单。
