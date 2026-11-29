# 升级到 7.2.2（MCSS NEXT）

> 适用：**7.2.1 → 7.2.2**。无数据库迁移。
> 7.2.2 把内置插件市场从 3 个扩展到 **41 个**，并完成 7.x 适配改造与逐插件实测。

## 1. 内置市场扩容

用户按清单选定 42 个拟收录插件；实际收录 **41 个**（fast-login 依赖链满足后仍导致全站 500，未收录）。

改造内容：

- `package.json` 的依赖约束统一改为 `^7.0.0`；fast-login 的 `mojang-verification` 约束改为 `^2.0`
- 6 个自带框架 vendor 的包只剥除 `illuminate/*`、`symfony/*`、`laravel/framework/*`，保留插件自身 SDK（Socialite / fideloper-proxy / predis / 云存储 SDK）
- oauth 家族的 `laravel/socialite` 改名 `mcss/socialite` 并同步重写 composer autoload 路径，避开 vendor 闸
- 清理上游包里缺失的 composer `$files` 引用（polyfill、psr7 functions），避免启动 fatal
- `trust-proxies` 的 `Request::HEADER_X_FORWARDED_ALL`（Laravel 11 已删除）改为四个现行常量的位或
- 全部包的 sha256 重算并写回 `resources/plugins/vendor-map.json`，vendor 标记清空

实测：41 个包在 Laravel 13 + Passport 13 上逐插件安装/启用并跑首页、登录、皮肤库、后台冒烟；依赖型插件（single-player-limit / oauth / mojang-verification 链）按依赖顺序复测。

## 2. 升级步骤

```bash
# 备份数据库与 .env；解压发布包覆盖代码，保留 storage/ 与 .env
php artisan config:clear && php artisan view:clear && php artisan route:clear && php artisan cache:clear
php artisan update
```

无迁移，`php artisan update` 只同步版本号与清缓存。

## 3. 验证要点

- 后台「插件市场」显示 **41** 个插件，含 oauth 家族、trust-proxies、各云存储插件
- 任选插件安装成功，页面不出现「自带 vendor」警示
- oauth 家族需先装 oauth 核心；authme/forum-integration 需先装 single-player-limit；mojang-verification 需先装 oauth

## 4. 回退远端市场

`.env` 设置 `PLUGINS_BUNDLED_MARKET=false` 并清配置缓存即可。
