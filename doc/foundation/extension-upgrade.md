# 业务扩展与框架升级

## 创建业务项目

```bash
./scripts/create-business.sh ../my_business "我的业务系统" foundation-vX.Y.Z
```

将 `foundation-vX.Y.Z` 替换为包含当前安全修复的实际已发布标签。从 GitHub 已发布标签创建完整的独立仓库，保留共同历史。脚本生成业务定位、文档入口、品牌、数据库示例和测试库设置，`upstream` 仅用于拉取框架更新。需要网络访问及仓库读取权限。旧标签不含新文档目录时，生成器补充当前工具附带的通用文档；代码版本仍由指定标签决定，文档不代表额外功能已实现。

`foundation-v1.0.1` 包含 PHP 各分支安全补丁下限及生成器基线校验。省略标签参数时，使用当前生成器所在仓库 `FOUNDATION_VERSION` 对应的标签；该标签必须已推送至 GitHub。

不复制真实环境文件、账号、依赖、缓存或数据库，不自动初始化或推送。创建后提交生成的项目配置，按业务 README 初始化；业务远程另用 `git remote add origin <业务仓库地址>` 配置。

每个业务项目独立配置 APP_KEY、数据库、Session Cookie、Redis/缓存前缀和队列名；Docker 卷和站点需另行设置。共享 Redis 时不要执行 `FLUSHDB` / `FLUSHALL`。

创建新业务系统或重写旧系统时，先按[安装、配置与检查](setup.md#php-运行环境与安全更新)准备满足安全补丁下限的 PHP 环境。发布标签可能早于安全修复，创建时须选择包含所需修复的实际已发布版本，不能把旧标签或本地未发布提交当作已修复版本。生成器在改写业务配置前检查目标清单与锁文件，拒绝 PHP 安全基线与当前生成器不一致或模拟 PHP 版本的标签；若拒绝，目标目录只保留克隆内容，不代表业务项目创建完成。旧系统的数据迁移、接口兼容和切换验收集中记录在业务项目的 `doc/business/requirements.md`，不直接复用旧系统的环境文件、Session 或数据库初始化状态。

## 业务扩展与文档边界

| 内容 | 入口 |
| --- | --- |
| Controller、Request、Resource、Model、Service、Policy | `api/app` 对应的 `Business` 子目录 |
| 服务绑定与业务路由 | `BusinessServiceProvider`、`api/routes/business.php` |
| 默认业务权限和菜单 | `api/database/seeders/Business/BusinessSeeder.php` |
| 页面和请求 | `web/src/pages/business`、`web/src/services/business` |
| 路由、品牌、权限及组件 | `web/config/businessRoutes.ts`、`web/src/business/` |

业务 API 位于 `/api/v1/business`，额外配置 `can` 权限，记录访问使用 Policy。权限建议为 `business.<resource>.<action>`。业务迁移仍放在 `api/database/migrations`，使用新增迁移演进。框架不能引用具体业务模型。

`doc/foundation/` 由框架维护，随版本更新；派生项目的 `doc/business/requirements.md` 维护业务目标，部署说明按需放在 `doc/business/`。根 README 只作入口，AGENTS 保留通用技术规范并采用业务定位。框架“业务无关”约束不应阻止业务仓库实现获准需求；框架更新时保留业务配置并审查通用规则变化，不整份覆盖或忽略文档。

## 框架升级

版本见 `FOUNDATION_VERSION`，标签为 `foundation-vX.Y.Z`。提交业务修改后：

```bash
git fetch upstream --tags
git switch -c upgrade/foundation-vX.Y.Z
git merge foundation-vX.Y.Z
```

替换为实际发布标签。按版本变化在实际运行环境安装锁定依赖、执行增量 `php artisan migrate`、`php artisan foundation:sync`，并重新构建前端。验证后合并回业务 `main`。不要覆盖目录或执行 `migrate:fresh`。

合并框架安全更新时，逐项核对 `api/composer.json`、`api/composer.lock`、架构门禁及通用技术规范。若 PHP 下限变化，先按安装说明升级实际运行环境，再安装锁定依赖并执行平台检查；业务项目不可为迁就旧运行环境而放宽安全约束。

`foundation:sync` 只补齐缺失的框架默认数据，保留已有配置，不执行迁移、业务种子或创建账号。命名卷内依赖需在容器内更新，WSL 的 vendor 不会自动同步进去。

### 从 v1.0.x 升级并启用账号登录

v1.1.0 增加可选账号登录。先确认 `foundation-v1.1.0` 已实际发布，再按上节合并该标签；本地版本文件变更不代表远端已发布。部署前备份数据库，安排维护窗口，在实际运行环境完成以下步骤：

1. 安装锁定依赖，执行 `php artisan migrate --force`、`php artisan foundation:sync`，重新构建并部署前端。增量迁移只新增可空、唯一的 `users.username`，并将邮箱改为可空，保留已有邮箱、用户 ID、密码、角色和权限；不会自动为旧用户生成账号。
2. 不设置新环境变量时继续使用邮箱登录，旧客户端的 `email` 请求保持兼容。业务自有的用户类型及邮箱使用处需支持 `email=null` 和新增的 `username` 字段，才能启用无邮箱用户。
3. 需要账号登录时，在业务项目私有 `api/.env` 增加 `FOUNDATION_USERNAME_LOGIN=true`，按部署方式刷新配置缓存并重启常驻服务。已有 `.env`、APP_KEY、数据库连接和账号均不覆盖。选项与账号格式见[认证、权限与密码](setup.md#认证权限与密码)。
4. 在用户管理中为旧用户设置唯一账号，或创建只有账号的新用户；首次管理员仍使用 `php artisan foundation:create-admin`。验证旧邮箱和新账号登录、错误密码、未登录访问及无权限访问后再退出维护。

这不需要重新初始化数据库，禁止执行 `migrate:fresh` 或重新创建现有用户。回滚迁移会移除账号字段并恢复邮箱非空约束，因此只要存在账号值或空邮箱，迁移就会拒绝回滚；须先在新版本中为所有用户补齐唯一邮箱、验证邮箱登录并清空账号字段，再回滚代码和迁移。不要直接关闭开关或切回旧版本来处理仅有账号的用户。

## 框架发布

安全约束或生成器基线更新后，须同步发布新版本，避免新生成器仍默认选择旧标签：

1. 更新 `FOUNDATION_VERSION`，同步本说明，保留已有发布标签。
2. 运行 `bash scripts/verify-foundation.sh` 及本次改动相关检查，审查差异并提交。
3. 将发布提交合入 `main`，在该提交创建与版本文件一致的附注标签，例如 `git tag -a foundation-v1.1.0 -m '基础框架 v1.1.0：支持可选账号登录'`。
4. 将 `main` 与新标签一并推送，例如 `git push --atomic origin main refs/tags/foundation-v1.1.0`；确认远端标签后，使用生成器向临时新目录派生，验证安全基线、业务定位及独立环境配置。

发布不得放宽 PHP 约束、移动旧标签或绕过生成器守卫；派生验证不安装依赖、不连接数据库或初始化业务环境。

## 文档升级约定

框架不维护 `doc/business/` 的具体内容。业务仓库在合并时保留自己的 README 介绍、AGENTS 定位和业务文档，吸收 `doc/foundation/` 的更新。已有项目迁移根 PROJECT.md 时由业务项目自行处理，生成脚本只用于创建新目录，不用于覆盖现有项目。
