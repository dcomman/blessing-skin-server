# 升级到 7.1.0（MCSS NEXT）

> 适用：**7.0.x → 7.1.0**。仍在 6.0.x 的站请先读 [UPGRADE-7.0.0.md](./UPGRADE-7.0.0.md)，再按 [UPGRADE-7.0.1.md](./UPGRADE-7.0.1.md)、[UPGRADE-7.0.2.md](./UPGRADE-7.0.2.md) 补齐。
> 7.1.0 是**修正版**：站点版本号终于不再自称 6.0.2，OAuth 授权页恢复多语言，没有新功能、没有迁移、没有配置项改名。

## 1. 修了什么

| # | 症状 | 根因 | 修复 |
|---|---|---|---|
| 1 | 页脚、关于页、安装向导、后台更新页全站显示 **6.0.2**，而代码其实是 7.0.x | `config/app.php` 的 `version` 自 6.0.3 fork 起从未改过，而它正是全站版本号的唯一来源 | 改为 `7.1.0`，`package.json` 同步；新增 `VersionTest` 校验格式、两处一致、主版本 ≥ 7 |
| 2 | OAuth 授权页（第三方应用请求授权时弹出的页面）整页英文，权限列表还直接把 `auth.oauth.scope.user.read` 这类 key 打在页面上 | Passport 13 不再自带授权视图，7.0.1 用一张最小 blade 应急：文案写死英文，且 `$scope->description` 存的是翻译 key，被原样输出 | 换回继承 `auth.base` 的 twig，复用 6.0.3 就在用的 `auth.oauth.*` 与 `general.cancel`；表单仍走 Passport 13 的 `auth_token` 协议 |
| 3 | 繁体中文（zh_TW）在 3D 预览按钮、最大材质宽度、材质过宽提示等 7 处显示英文 | 上游后加的 7 个条目只进了 `en` 与 `zh_CN`，其余 12 种语言一直靠 en 兜底 | 补齐 zh_TW；新增 `LangKeyParityTest` 锁住 `en` ↔ `zh_CN` 的 key 对齐 |

> 授权页的对照（工作机实测，zh_CN 站点）：
> 旧 blade → `Authorization Request - … / Demo App is requesting permission to access your account. / auth.oauth.scope.user.read / Authorize / Cancel`
> 新 twig → `授权 - … / 第三方应用 Demo App 正在向您请求获取权限。/ 登录并读取您的个人信息 / 授权 / 取消`

## 2. 升级步骤

```bash
# 0) 备份数据库与站点目录（含 storage/）
# 1) 替换代码（git 拉取 7.1.0，或覆盖发布包；保留 storage/ 与 .env）
# 2) 依赖：发布包已含 vendor/；从 git 升级则执行
composer install --no-dev --optimize-autoloader
# 3) 清缓存（版本号与视图都变了，必须清）
php artisan config:clear && php artisan view:clear && php artisan route:clear
# 4) 主动跑一次更新（推荐，见下节）
php artisan update
```

### 2.1 第一个请求会自动跑一次 `update`

`RedirectToSetup` 中间件在 `config('app.version') > option('version')` 时会**自动执行 `php artisan update`**（等价于 `migrate --force` + `view:clear` + 重写 `install.lock` + `Cache::flush()`）。7.1.0 把版本号从 6.0.2 提到 7.1.0，所以**换完代码后的第一个 HTTP 请求会触发它**。

- 已实测（工作机 7.0.2 站点）：`config=7.0.2 / option=6.0.2` → 请求首页返回 200 → `option` 变为 `7.1.0`，日志无异常。
- 该动作会 `Cache::flush()`，把全站缓存（含 `scopes` 缓存）清空后按需重建；不要在流量高峰完成切换。
- 想避免「第一个访客踩到」：换完代码先手动 `php artisan update`，再放流量。

## 3. 数据库变更

**没有迁移。** 执行 `php artisan migrate` 会得到 `Nothing to migrate`。

唯一被改写的是 `options` 表里的 `version` 行——由上面的 `update` 命令从旧值同步为 `7.1.0`，这是它的既有职责，不是 schema 变更。

## 4. 行为变化

| 项 | 7.0.2 | 7.1.0 |
|---|---|---|
| 页脚 / 关于 / 安装向导 / 后台更新页的版本号 | 6.0.2 | **7.1.0** |
| `GET /oauth/authorize` 的文案 | 英文硬编码，权限项显示翻译 key 原文 | 跟随站点语言（zh_CN / zh_TW / en …），权限项显示人话 |
| 授权页外观 | 独立样式的最小卡片，与站点其他页不一致 | 与登录页同款（继承 `auth.base`） |
| zh_TW | 7 个条目显示英文 | 补齐 |
| 首次请求 | 无动作 | 自动执行一次 `update`（见 §2.1） |

## 5. 升级后自检（1 分钟）

1. 打开首页拉到页脚，或进「后台 → 更新」，确认版本号显示 **7.1.0**。
2. 用一个 OAuth 应用走一次授权流程，确认页面是中文、权限列表是人话（不是 `auth.oauth.scope.*`）。
3. 切到繁体中文，确认 3D 预览的播放/暂停、披风鞘翅切换是中文。

## 6. 构建侧（只影响自行编译的人）

| 项 | 变化 |
|---|---|
| 新增测试 | `VersionTest`（版本号单一来源）、`OAuthAuthorizeViewTest`（授权页文案/scope/表单协议）、`LangKeyParityTest`（en ↔ zh_CN key 对齐） |
| `package.json` | `version` 与 `config/app.php` 同步为 7.1.0 |

## 7. 回滚

7.1.0 **没有迁移**，回滚只需换回 7.0.2 的代码并清缓存。

注意：`options.version` 已被 `update` 写成 `7.1.0`，回滚后它比 `config` 的 `6.0.2` 大——`RedirectToSetup` 只在 `config > option` 时动作，因此不会误触发。若追求完全一致，可执行：

```bash
php artisan tinker --execute="option(['version' => '6.0.2']);"
```
