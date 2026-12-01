# 升级到 7.2.4（MCSS NEXT）

> 适用：**7.2.3 → 7.2.4**。仍在 7.2.2 或更早的站，请先按对应升级说明逐级升级。
> 7.2.4 无数据库迁移：修复内置市场中 OAuth 系列插件在 Laravel 13 下的启动错误，并移除 `usm-api` 中上游遗留的失效路由。

## 1. OAuth 系列插件兼容性修复

Laravel 13 的 `Manager::extend()` 会把自定义 driver 闭包的 `$this` 重绑到 `SocialiteManager`，导致 OAuth 插件在调用 `Socialite::driver()` 时把 provider 名称当作配置数组使用，抛出 `Cannot access offset of type string on string`，表现为启用 `mojang-verification` 后访问 `/mojang/verify` 返回 500。

修复内容：`SocialiteWasCalled::extendSocialite()` 闭包改为显式捕获外层实例，并把 `buildProvider()` 暴露为 public。以下 **5 个自带该 vendor 的包**均已同步修复（运行时实际加载哪一份取决于插件启用顺序）：

- `oauth` 1.0.6
- `oauth-github` 0.2.5
- `oauth-google` 0.1.5
- `oauth-littleskin` 0.2.6
- `oauth-microsoft-live` 0.2.6

**已装站点注意**：升级只更新内置市场的 zip，不会自动替换 `plugins/` 下已安装的插件目录。若之前安装过上述插件，请在后台「插件管理」中重新安装/更新到本次随包分发的版本，修复才会生效。

## 2. usm-api 移除失效路由

`usm-api` 1.2.3 的上游包中注册了 `textures/{hash}` 路由，但从未随包提供 `TextureController.php`，访问即 500。7.2.4 移除该失效路由，保留可用的 `/usm/{player}.json`。

## 3. 内置市场包更新

上述 6 个 zip 的 sha256 已变更，`registry_zh_CN.json` / `registry_en.json` / `vendor-map.json` 同步更新；内置市场仍为 **39** 个插件，数量不变。升级后市场列表中的 `registered` 标记应全部为 true。

## 4. 升级步骤

```bash
# 备份数据库与 .env；解压发布包覆盖代码，保留 storage/ 与 .env
php artisan config:clear && php artisan view:clear && php artisan route:clear && php artisan cache:clear
php artisan update
```

无数据库迁移，`php artisan update` 只同步版本号与清缓存。

## 5. 验证要点

- 后台「关于」/页脚版本号为 **7.2.4**
- 后台「插件市场」显示 **39** 个插件；oauth 家族 5 包与 usm-api 的 `registered` 标记为 true
- 安装/更新 oauth + oauth-github + mojang-verification 后，访问 `/mojang/verify` 能正常跳转到 Microsoft 登录页（需配置 `MICROSOFT_KEY` / `MICROSOFT_SECRET` / `MICROSOFT_REDIRECT_URI`），不再 500
- 安装/更新 usm-api 后，访问 `/usm/textures/任意值` 返回 **404** 而非 500
- 首页 `/`、皮肤库 `/skinlib`、后台 `/admin` 均 200，`storage/logs/laravel.log` 无新增错误

## 6. 回退

- 代码：用 7.2.3 发布包覆盖即可（无数据库变更，无需回滚库）
- 若回退到 7.2.3 后继续使用旧 OAuth 插件包，`/mojang/verify` 的 500 会复现
