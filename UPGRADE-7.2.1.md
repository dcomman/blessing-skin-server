# 升级到 7.2.1（MCSS NEXT）

> 适用：**7.2.0 → 7.2.1**。仍在 7.1.x 或更早的站，请先按 [UPGRADE-7.2.0.md](./UPGRADE-7.2.0.md) 升到 7.2.0。
> 7.2.1 只做一件事：**随发布包内置一个小型插件市场**，让没有外网或无法访问 cloudfront 的站点也能安装经过实测的插件。无数据库迁移。

## 1. 内置插件市场

`resources/plugins/market/` 随发布包分发，包含：

| 插件 | 版本 | 实测结论（T11） |
|---|---|---|
| eruda | 1.0.1 | 完全兼容 Laravel 13 + Passport 13 |
| yggdrasil-api | 5.2.1 | 完全兼容，Yggdrasil 全端点正常 |
| yggdrasil-connect | 6.2.0 | 完全兼容，Yggdrasil Connect 正常 |

- `registry_zh_CN.json` / `registry_en.json`：从社区 registry 原样摘取的条目
- `*.zip`：从镜像下载的原版包，sha256 与 `resources/plugins/vendor-map.json` 完全一致，均为无 vendor 的干净包
- `README.md`：来源、版权与更新步骤

后台「插件市场」默认读取这份内置清单并安装内置 zip，**不再请求 cloudfront**。原有 vendor 三道闸、sha256 篡改告警与运行时扫描全部保留。

## 2. 回退到远端市场

如需恢复社区完整市场（45 个插件），在 `.env` 中设置：

```dotenv
PLUGINS_BUNDLED_MARKET=false
```

然后清配置缓存：`php artisan config:clear`。远端 registry 仍由 `PLUGINS_REGISTRY` 指定，默认 `https://bs-plugins.littleservice.cn/registry_{lang}.json`。此时安装仍会走包内 `dist.url`，若该 URL 指向 cloudfront 且网络不通，安装会失败 —— 这是 7.2.0 及以前的行为。

## 3. 升级步骤

```bash
# 0) 备份数据库与 .env
# 1) 解压发布包覆盖代码，保留 storage/ 与 .env
# 2) 依赖：发布包已含 vendor/；从 git 升级则 composer install --no-dev --optimize-autoloader
# 3) 清缓存
php artisan config:clear && php artisan view:clear && php artisan route:clear && php artisan cache:clear
# 4) 同步版本号
php artisan update
```

**无迁移**：`php artisan update` 只同步版本号与清缓存。

## 4. 验证要点

- 后台「插件市场」列表显示 3 个插件（eruda 1.0.1 / yggdrasil-api 5.2.1 / yggdrasil-connect 6.2.0）
- 点「安装」直接成功，无需访问 cloudfront
- 安装后插件卡片无「自带 vendor」警示徽章
- `PLUGINS_BUNDLED_MARKET=false` 可恢复远端市场
