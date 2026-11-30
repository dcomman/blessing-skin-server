# 升级到 7.2.3（MCSS NEXT）

> 适用：**7.2.2 → 7.2.3**。仍在 7.2.1 或更早的站，请先按 [UPGRADE-7.2.2.md](./UPGRADE-7.2.2.md) 升到 7.2.2。
> 7.2.3 无数据库迁移：后台认证方式改为下拉联动、内置市场精简到 39 个、移除日语语言包、首页内置默认底图。

## 1. 后台「认证方式」下拉联动

「站点配置 → 人机验证」原来的 `reCAPTCHA` 标题栏改为「认证方式」下拉，下方表单随选择联动，只显示当前方式的字段：

| 取值 | 面板 |
|---|---|
| `builtin` | 内置（无第三方依赖） |
| `recaptcha` | reCAPTCHA v2 |
| `tcaptcha` | 腾讯防水墙 |
| `necaptcha` | 网易易盾 |
| `turnstile` | Cloudflare Turnstile |

原有配置项名称与存储位置未变，升级后已选方式与已填密钥都会保留；标题栏恢复 AdminLTE 卡片样式，与页面其它卡片一致。

## 2. 内置插件市场 41 → 39

以下两个插件经确认已无用，从 `resources/plugins/market/` 移出，registry 与 `vendor-map.json` 条目一并删除：

- `yggdrasil-connect` 6.2.0
- `fix-v4-update` 0.2.1

**已安装这两个插件的站点**：升级只覆盖代码与内置市场清单，不会删除 `plugins/` 下已安装的插件目录，站点不受影响；但市场不再提供它们的下载与更新入口，如需清理请在后台「插件管理」自行卸载。

## 3. 移除日语语言包

`resources/lang/ja_JP/` 整目录删除，支持语言由 13 种变为 **12 种**。

**已把站点语言设为日语（`ja_JP`）的站**：升级后该语言不再存在，界面会回落到默认语言，请在后台「站点配置 → 语言」重新选择 `zh_CN` / `zh_TW` / `en`。

## 4. 首页内置默认底图

- 新增 `public/images/bg.webp`（1920×1080，约 114 KB），随发布包分发，不依赖前端构建
- `config/options.php` 的 `home_pic_url` 默认值由 `./app/bg.webp` 改为 `./images/bg.webp`
- `resources/views/home.twig` 补 `background-size: cover` 等铺满规则，并加一层上 0.35 / 中 0.12 / 下 0.45 的黑色渐变暗角，白字标题在夜景上可读；版权栏只提层级、不改定位

**已装站点注意**：后台设置优先于配置默认值。如果 `options` 表里已存 `./app/bg.webp`，升级**不会**自动修改，需在「站点配置 → 首页背景图」填 `./images/bg.webp`，或清空该项走新默认值；若希望保留自定义背景图则无需改动。

## 5. 升级步骤

```bash
# 备份数据库与 .env；解压发布包覆盖代码，保留 storage/ 与 .env
php artisan config:clear && php artisan view:clear && php artisan route:clear && php artisan cache:clear
php artisan update
```

无迁移，`php artisan update` 只同步版本号与清缓存。

## 6. 验证要点

- 后台「站点配置 → 人机验证」标题栏为「认证方式」下拉，切换 5 种方式时下方表单随之切换，保存后回显正确
- 后台「插件市场」显示 **39** 个插件，列表中没有 `yggdrasil-connect` 与 `fix-v4-update`
- 后台语言列表 12 种，没有日语；界面文案无缺失键
- 首页 `/` 返回 200，`/images/bg.webp` 返回 `200 image/webp`，首页底图铺满且标题清晰

## 7. 回退

- 代码：回到 7.2.2 发布包覆盖即可（无数据库变更，无需回滚库）
- 首页底图：把 `options.home_pic_url` 改回原值，或删除该行走配置默认
- 内置市场：`.env` 设 `PLUGINS_BUNDLED_MARKET=false` 可切回远端社区 registry
