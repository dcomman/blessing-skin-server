# 升级到 7.3.0（MCSS NEXT）

> 适用：**7.2.6 → 7.3.0**。仍在 7.2.5 或更早的站，请先按对应升级说明逐级升级。
> 本版**新增一张数据库表**，由 `php artisan update` 自动迁移；无破坏性变更、无配置结构变更。
>
> **关于 7.3.0-rc.1**：本说明同时适用于预发布包 `7.3.0-rc.1` 与正式版 `7.3.0`，两者代码内容一致，仅版本号字符串不同。rc 包内页脚/后台会显示 `7.3.0-rc.1`；`update.json` 在 rc 阶段**保持指向 7.2.6**，不会把生产站推向预发布版。

本版包含四类改动：站点审计日志、syslog 外发、内置插件多语言化、第三方插件再分发声明。

## 1. 站点审计日志（新增）

新增 `audit_logs` 表与后台「操作日志」页，记录**谁在什么时候对什么做了什么**，用于满足《工作机规格与安全基线口径》偏离登记第 1 项「审计日志集中留存 ≥ 6 个月」的补偿措施（代码侧提供审计表 + 留存天数配置）。

| 项 | 说明 |
|---|---|
| 记录范围 | **34 个动作**：登录成功/失败、登出、注册、密码重置与修改、昵称 / 邮箱 / 头像 / 邮箱验证变更、积分变更、用户封禁 / 删除 / 自删 / 权限变更、角色创建 / 改名 / 删除 / 换所有者 / 材质切换、材质上传 / 删除 / 改名 / 设隐私 / 改类型、举报提交 / 受理 / 驳回、插件启用 / 禁用 / 删除、市场安装、站点配置修改 |
| 字段 | `actor_id` / `actor_name` / `action` / `target_type` / `target_id` / `ip` / `user_agent` / `detail` / `created_at` |
| 写入策略 | 先写库再外发；写入失败只记 `laravel.log` 警告，**不打断登录、上传等主流程** |
| 后台页面 | `/admin/logs`：按动作 / 操作者 / IP / 日期筛选，详情展开，分页；`/admin/logs/export` 导出 CSV（UTF-8 BOM，单次上限 5 万行） |
| 不可篡改 | 后台**不提供删除或修改入口**；过期记录只能由命令清理 |
| 保留期 | 配置项 `audit_log_retention_days`，默认 **180 天**，后台「站点配置 → 常规选项」可改 |

`actor_name` 是冗余保存的：账号被删除或改名后，历史记录仍能辨认出操作者。

**不记录**：密码、token、材质像素、配置项的具体值（配置修改只记字段名）。

### 清理命令需要自行配置 cron

项目本身没有任务调度约定，`audit:prune` 不会自动运行。请在服务器上按保留期配置一条定时任务：

```bash
# 每天 03:00 清理超过保留期的审计记录
0 3 * * * cd /path/to/site && php artisan audit:prune >> /dev/null 2>&1
```

命令支持 `--days=N` 覆盖保留期、`--dry-run` 只统计不删除。

## 2. syslog 外发（新增，默认关闭）

管理员可在「站点配置 → 常规选项」把审计日志同步到外部日志系统（rsyslog / Graylog / Loki / SIEM）。

| 配置项 | 默认值 | 说明 |
|---|---|---|
| `audit_log_syslog_enabled` | **关闭** | 总开关 |
| `audit_log_syslog_target` | `udp://127.0.0.1:514` | 支持 `local`（本机 syslog 服务）、`udp://host:port`、`tcp://host:port`、`udg:///dev/log` |
| `audit_log_syslog_facility` | `local0` | `user` / `local0`–`local7` |
| `audit_log_syslog_tag` | `mcss-audit` | APP-NAME，≤ 48 字符 |

- 报文为 **RFC 5424 + 单行 JSON**，`MSGID` 即动作名，常见收集器无需另写解析器。
- 按动作分级：登录失败、封禁为 `warning`；删号、删插件为 `notice`；其余 `info`。SIEM 可直接按优先级告警。
- 外发失败**不回滚、不重试**，每请求最多记一条警告；同一请求连续 3 次失败即熔断，避免拖慢站点。
- 后台「操作日志」页有「发送测试消息」按钮，可当场验证收集器是否可达。

**默认关闭是刻意的**：开启后玩家 IP 与 User-Agent 会离开本站，是否外发由运维决定。

## 3. 内置插件多语言化（T41）

`forum-integration`、`share-registration-link`、`textures-aliyun-oss`、`textures-qcloud-cos`、`textures-qiniu-storage` 五个插件的硬编码文案改为多语言，新增 `lang/zh_CN` 实值与 `lang/en` 占位。语言为中文的站点，管理页与前台提示不再出现英文原文。

## 4. 第三方插件再分发声明（T40）

随包新增 `resources/plugins/market/NOTICE-THIRD-PARTY.md`，履行 MIT 许可证「版权声明与许可通知须包含在所有副本或实质性部分中」的义务，并列明本 fork 对 39 个内置插件所做的七类修改。

同时更新 5 个插件包与 `registry_*.json` / `vendor-map.json` 的 sha256 指纹。**指纹不一致的旧包（尤其从第三方渠道获取的）不要再使用**，市场安装会校验失败。

## 5. 升级步骤

```bash
# 1) 备份数据库与 .env，以及整个站点目录（含 storage/）
# 2) 解压 7.3.0 发布包覆盖代码，保留 .env / storage/ / plugins/
php artisan config:clear && php artisan view:clear && php artisan route:clear && php artisan cache:clear
php artisan update
```

`php artisan update` 会自动执行迁移，创建 `audit_logs` 表。若站点此前从未跑过 `update`，请先确认数据库账号有 `CREATE TABLE` 权限。

**注意**：`update.json` 在 `7.3.0-rc.1` 阶段**未更新**（仍为 7.2.6），只有正式版 `7.3.0` 才会把 `latest` 指向 7.3.0。已按 T32 配置自有更新清单的站，等正式版发布后再覆盖 `public/update.json`。

## 6. 验证要点

- 页脚 / 后台「关于」版本号为 **7.3.0**（rc 包为 `7.3.0-rc.1`）
- 数据库存在 `audit_logs` 表，字段与索引齐全
- 登录一次 → `/admin/logs` 出现「登录成功」；故意输错密码 → 出现「登录失败」
- 后台侧边栏出现「操作日志」入口，筛选与 CSV 导出可用（Excel 打开中文不乱码）
- 「站点配置」可见审计保留天数与 4 个 syslog 配置项；开启后点「发送测试消息」返回成功
- 启用任一 T41 改造过的插件，管理页文案为中文
- `/`、`/skinlib`、`/admin` 均 200，`storage/logs/laravel.log` 无新增错误

## 7. 回退

用 7.2.6 发布包覆盖即可，`audit_logs` 表可以保留（7.2.6 不读取该表，不影响运行）；如需彻底还原，手动 `DROP TABLE audit_logs`。已开启的 syslog 配置项在 7.2.6 中不会被读取，无副作用。
