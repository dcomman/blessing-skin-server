# 升级到 7.0.1（MCSS NEXT）

> 适用：**7.0.0 → 7.0.1**。仍在 6.0.x 的站请先读 [UPGRADE-7.0.0.md](./UPGRADE-7.0.0.md)，再按本文补一步。
> 7.0.1 只修缺陷，**没有新功能、没有配置项改名、没有破坏性变更**。

## 1. 修了什么

| # | 症状 | 根因 | 修复 |
|---|---|---|---|
| 1 | 站内「OAuth 应用」页面能打开，但列表为空、创建/改名/删除全部失败（浏览器网络面板里 `GET/POST/PUT/DELETE /oauth/clients` 全是 404） | Passport 13 移除了这四个端点，而前端页面仍按 Passport 11 的接口调用 | 应用层补回四个端点（`OAuthClientController`），复用 Passport 自己的 `ClientRepository`，只允许操作当前用户自己的应用 |
| 2 | 全新安装后 `php artisan passport:client` 报 `NOT NULL constraint failed: oauth_clients.id`（MySQL 上是 `Field 'id' doesn't have a default value`） | 应用自带的 5 个 oauth 迁移与 Passport 13 的迁移**文件名完全相同**，全新安装实际跑的是 Passport 版（UUID 主键），而配置里 `client_uuids = false` 让模型按自增整型生成 ID | 移除应用侧的 5 个同名迁移副本，建表由 Passport 13 唯一负责；客户端 ID 类型改为**运行时探测**（UUID 列→UUID，整型列→自增） |
| 3 | 6.0.x 时期创建、升级到 7.0.0 的 OAuth 客户端，用原 client secret 换 token 失败（`invalid_client`） | Passport 13 用 `Hash::check()` 校验 secret，而 6.0.x 存的是明文 | 新增迁移把非哈希的 secret 就地用 `Hash::make()` 重写；**客户端拿到的原 secret 不变**，校验透明通过 |

> 修复 2 后的两种库形态：**全新安装** → `oauth_clients.id` 为 UUID（Passport 13 官方结构）；**从 6.0.x 升级** → 保持原整型主键与 `redirect` / `user_id` 列。两种形态都受支持，无需手工改表。

## 2. 升级步骤

```bash
# 0) 备份数据库与站点目录（含 storage/）
# 1) 替换代码（git 拉取 7.0.1，或覆盖发布包；保留 storage/ 与 .env）
# 2) 依赖：发布包已含 vendor/，从 git 升级则执行
composer install --no-dev --optimize-autoloader
# 3) 数据库迁移（本次只有 1 条新迁移真正执行，见下节）
php artisan migrate --force
# 4) 清缓存
php artisan config:clear && php artisan view:clear && php artisan route:clear
```

从 7.0.0 换代码升级时**不需要**重跑 `php artisan passport:install` / `passport:keys`，密钥文件保持原样。

## 3. 数据库变更

- **新增 1 条迁移**：`2026_11_29_000000_hash_legacy_oauth_client_secrets`。它只处理「secret 不是哈希值」的行，已是哈希的行原样跳过，可重复执行。
- **移除 5 个迁移文件**（`2016_06_01_000001` … `000005`）。它们与 Passport 13 的同名文件一直被后者覆盖、从未真正执行过，删除**不会**产生待执行迁移，也不会影响 `migrations` 表里的历史记录。
- 老库执行 `migrate` 的预期输出：只有上面那 1 条 `DONE`，其余为 `Nothing to migrate`。

> 迁移 3 执行后，**数据库里不再保存明文 client secret**。这本身也是一项安全改进。已在用的应用无需重新分发密钥。

## 4. 行为变化

| 项 | 7.0.0 | 7.0.1 |
|---|---|---|
| OAuth 应用列表的「Client Secret」列 | 显示明文（Passport 11 行为，实际已不生效） | 只在**创建成功的那一次**显示新密钥，之后显示 `—`；忘记只能删除重建 |
| 回调地址校验 | 无 | 必须是 `http` / `https` URL，长度 ≤ 2048；非法值返回 422 |
| 越权访问他人应用 | 无接口可调 | 一律 404，不会泄露应用是否存在 |

## 5. 升级后自检（3 分钟）

1. 打开 `/user/oauth/manage`，点「创建应用」，填名称与回调 URL → 列表应立即出现该应用，且显示一次 secret。
2. 点名称旁的编辑按钮改名、点回调旁的编辑按钮改 URL → 刷新页面后仍生效。
3. 点删除 → 应用从列表消失。
4. 全新安装的站额外验证：`php artisan passport:client --name=SmokeTest` 能拿到 `Client ID`（UUID 或数字）与 `Client Secret`。

## 6. 回滚

代码回退到 7.0.0 tag 即可。**注意**：迁移 3 不可逆（明文已被哈希覆盖），但回滚到 7.0.0 后旧代码用明文比较 secret 会失败——因此回滚同时需要恢复升级前的数据库备份。仅回滚代码、不恢复数据库，会让所有 OAuth 客户端无法换 token。

## 7. 已知遗留（未在 7.0.1 处理）

1. OAuth 授权页（`/oauth/authorize`）仍是项目自带视图，文案为英文硬编码，未接站点 i18n。
2. `passport:client` 的交互式提问在部分终端下不能正确回显，可用 `--name` / `--redirect_uri` 直接传参规避。
3. 插件若自行调用 `/oauth/clients`，7.0.1 起可用，但请只用这四个端点，不要依赖 Passport 内部结构。
