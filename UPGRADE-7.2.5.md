# 升级到 7.2.5（MCSS NEXT）

> 适用：**7.2.4 → 7.2.5**。仍在 7.2.3 或更早的站，请先按对应升级说明逐级升级。
> 7.2.5 新增材质评分（1–5 星）：**会创建一张新表**，`php artisan update` 会自动执行迁移。

## 1. 材质评分

材质详情页新增「材质评分」一行：显示平均分与参与人数，登录且已验证邮箱的用户可以点星星打分。

| 项 | 说明 |
|---|---|
| 分值 | **1–5 星**，1 星最差、5 星最好；不接受 0 分与 6 分 |
| 投票 | 每个用户对每个材质**一票**，重复评分覆盖原值，不会叠加 |
| 计入 | 仅登录用户可评分；未登录只显示统计，不显示星星 |
| 数据 | 新表 `texture_ratings`（`tid` / `uid` / `rating`，`unique(tid, uid)`） |
| 接口 | `PUT /texture/{texture}/rating`，参数 `rating`（1–5 整数） |

平均分按一位小数展示（如 `3.5 / 5 (2)`），无评分时显示「暂无评分」。

## 2. 升级时的注意事项

- **会自动建表**：`php artisan update` 内部执行 `migrate --force`，`texture_ratings` 表随之创建；手工覆盖代码的站请务必跑一次 `php artisan migrate --force`。
- **前端资源必须同包覆盖**：评分控件在前端 bundle 里，只覆盖 `app/` 而不更新 `public/app/` 与 `resources/views/assets/app.twig` 时，页面不会出现评分行。用发布包整包覆盖即可避免。
- 真实站点实测暴露并已在本版修掉三个问题：文案写进了服务端语言文件（页面直接显示 `skinlib.show.rating`）、评分统计在挂载时被快照导致永远显示「暂无评分」、`useBlessingExtra` 在页面未注入 key 时把默认值丢掉。升级后这些都不需要手工处理。

## 3. 升级步骤

```bash
# 备份数据库与 .env；解压发布包覆盖代码，保留 storage/ 与 .env
php artisan config:clear && php artisan view:clear && php artisan route:clear && php artisan cache:clear
php artisan update
php artisan migrate --force   # 用 update 时已自动执行，手工覆盖部署的站需要单独跑
```

## 4. 验证要点

- 页脚 / 后台「关于」版本号为 **7.2.5**
- `/skinlib/show/{tid}` 出现「材质评分」行：无评分时显示「暂无评分」，有评分时显示 `平均分 / 5 (人数)`
- 登录后该行出现 5 颗星，点击即保存（提示「评分已保存」），刷新页面星星与平均分保持
- 同一账号重复点击只改分、不增加人数；未登录访问该页看不到星星，直接调接口返回 401
- 首页 `/`、皮肤库 `/skinlib`、后台 `/admin` 均 200，`storage/logs/laravel.log` 无新增错误

## 5. 回退

- 代码：用 7.2.4 发布包覆盖即可；评分行随前端 bundle 消失，接口路由不再注册
- 数据库：`texture_ratings` 表可保留（不影响旧版运行），需要彻底还原时手动 `DROP TABLE texture_ratings`
