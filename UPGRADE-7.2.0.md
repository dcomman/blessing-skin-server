# 升级到 7.2.0（MCSS NEXT）

> 适用：**7.1.x → 7.2.0**。仍在 7.0.x 或更早版本的站，请按顺序先读 [UPGRADE-7.0.0.md](./UPGRADE-7.0.0.md)、[UPGRADE-7.0.1.md](./UPGRADE-7.0.1.md)、[UPGRADE-7.0.2.md](./UPGRADE-7.0.2.md)、[UPGRADE-7.1.0.md](./UPGRADE-7.1.0.md) 补齐再升级。
> 7.2.0 是**功能 + 安全修正版**：新增后台语言列表管理、插件 vendor 守卫与市场哈希指纹、可切换的人机验证方式（含国内服务商），并修复皮肤预览/头像缓存导致的 500。**无数据库迁移，无配置项改名**；但新增了若干 option，且有 2 处需要管理员注意（见第 4 节）。

## 1. 新功能

### 1.1 后台「多语言」改为语言列表

- 已安装语言以列表展示，可启用 / 停用；可从已安装列表中移除（只摘列表，语言包文件仍留在磁盘）、可上传 zip 添加语言包。
- 词条覆盖移到 `/admin/i18n/{locale}/lines` 详情页；`zh_TW` 正名为「中文（繁体）」。
- 升级兼容：`LEGACY_DEFAULT` 保证升级站与全新安装的默认语言菜单都保持旧的 5 种（en / zh_CN / zh_TW / es_ES / ru_RU），不会突然多出语言。

### 1.2 插件安全：vendor 守卫 + 市场哈希指纹

- **vendor 三道闸**：上传 / wget / 市场安装解包前检查 zip 内是否夹带 `vendor/(illuminate|symfony|laravel)/*`，命中直接拒装不落盘；启用时再拒一次；扫描时发现也强制停用（手工拷进来的同样拦）。后台插件卡片显示「自带 vendor」徽章。
- **版本桥接**：`plugins.legacy_target` 默认 `6.0.2`，让 `^4|^5|^6` 时代插件约束在 7.x 视为满足（市场 45 插件全部可装）；设为 `null` 可恢复严格约束。
- **市场哈希指纹**：内置 `resources/plugins/vendor-map.json`（`name + version → {sha256, vendor[]}`）。命中地图且 vendor 非空 → **下载前即拒**；下载后 sha256 与地图不符 → 日志告警；列表标注 `registered` / `vendor`。运行时扫描结果始终优先于地图判定。
- 坏 `package.json`（非法 JSON / 缺 `name` / 缺 `version`）不再打穿插件扫描，记日志跳过。
- 刷新地图（发版时已生成，管理员一般无需操作）：

```bash
php artisan plugin:generate-vendor-map --mirror-base=https://bs-plugins.littleservice.cn
```

### 1.3 人机验证方式可选（含国内服务商）

后台「通用 → reCAPTCHA」表单新增**认证方式下拉**，五选一：

| 方式 | 需要的配置 |
|---|---|
| 内置图片验证码（默认） | 无 |
| Google reCAPTCHA | sitekey / secretkey，可选隐藏式 |
| 腾讯云验证码 TCaptcha | `tcaptcha_app_id` / `tcaptcha_secret_key` |
| 网易易盾验证码 | `necaptcha_captcha_id` / `secret_id` / `secret_key` |
| Cloudflare Turnstile | `turnstile_sitekey` / `turnstile_secretkey` |

**升级兼容**：老站只配置了 `reCAPTCHA secretkey`、没有新选项的，会自动继续用 reCAPTCHA，行为不变；想切换下拉选项时再填对应服务商密钥。使用腾讯 / 易盾 / Turnstile 时，服务器需能访问对应服务商域名。

## 2. 修了什么

| 症状 | 根因 | 修复 |
|---|---|---|
| 皮肤库缩略图、头像首次打开正常，刷新后一直 500 | Laravel 13 升级加的 `cache.serializable_classes=[]` 禁止对象反序列化，而预览/头像缓存把完整 `Response` 对象塞进了 file cache → `__PHP_Incomplete_Class` | 改成缓存纯字节数组、每次命中重建 Response；顺带把 `height` 加进预览缓存键 |
| 部分测试夹具/旧数据没有 `vendor` 字段时，插件管理页报 `TypeError: Cannot read properties of undefined (reading 'length')` | T12 的 vendor 徽章未做空值防护 | 加 `plugin.vendor &&` 防护 |

## 3. 升级步骤

```bash
# 0) 备份数据库与站点目录（含 storage/ 与 .env）
# 1) 替换代码：解压发布包覆盖，保留原有 storage/ 与 .env；或从 git 拉取 7.2.0 tag
# 2) 依赖：发布包已含 vendor/；从 git 升级则执行
composer install --no-dev --optimize-autoloader
yarn install --frozen-lockfile && yarn build   # 从 git 升级且需要重建前端资源时
# 3) 清缓存
php artisan config:clear && php artisan view:clear && php artisan route:clear
# 4) 主动跑一次更新
php artisan update
```

**无迁移**：7.1.0 → 7.2.0 没有新增 / 修改表结构，`php artisan update` 只同步版本号与清缓存。和 7.1.0 一样，`RedirectToSetup` 中间件在检测到 `config('app.version') > option('version')` 时会自动跑一次 `update`（含 `Cache::flush()`），**换完代码后第一个 HTTP 请求会触发**；建议先手动执行 `php artisan update` 再放流量。

## 4. 管理员注意

1. **升级后建议清一次应用缓存**（`php artisan cache:clear`），让旧的预览/头像缓存条目（`Response` 对象）失效；新代码即使命中旧键也不会再报错，但清掉更干净。
2. 插件兼容放行是**默认开启**的（`plugins.legacy_target='6.0.2'`）。若你的站点需要严格约束，在后台插件设置里把它设为 `null`。放行前仍会经过 vendor 冲突检测，夹带框架 vendor 的插件依旧拒装。
3. 语言列表的「移除」只摘列表不删文件；重新添加时可从已装列表恢复。
4. 测试材质：本次工作机升级实测用到的 T15 材质是公开状态，演示站如不需要请及时删除或设为私有。

## 5. 验证要点

升级后建议快速核对：

- 首页 `/` 返回 200，页脚版本号为 **7.2.0**，`option('version')` 已同步；
- 后台 `/admin/options` 认证方式下拉出现 5 项；
- `/skinlib` 皮肤缩略图连续刷新 2 次均正常显示（不再 500）；
- `/admin/plugins` 与 `/admin/i18n` 两个页面正常；
- `php artisan plugin:list` 不因坏 `package.json` 崩溃。
