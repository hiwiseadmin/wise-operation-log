# wiseadmin/wise-operation-log

> 适用：WiseAdmin 1.0+ / PHP 8.1+ / ThinkPHP 8
> 状态：稳定
> 可独立使用：是 —— Attribute 注解与日志服务可独立使用；后台日志页依赖宿主后台壳
> 直接依赖：`topthink/framework`、`wiseadmin/wise-support`
> 可选依赖：`topthink/think-queue`、`topthink/think-migration`
> 生态入口：[WiseAdmin 框架](https://www.wiseadmin.top/) · [文档](https://docs.wiseadmin.top/) · Demo：`composer create-project wiseadmin/framework`

> 基于 PHP 8 Attribute 的声明式操作日志记录，支持敏感数据脱敏、独立审计日志、异常检测与自动归档。

[![PHP Version](https://img.shields.io/badge/PHP-%3E%3D8.1-blue)](https://www.php.net)
[![ThinkPHP](https://img.shields.io/badge/ThinkPHP-%5E8.0-green)](https://www.thinkphp.cn)
[![License](https://img.shields.io/badge/license-Apache%202.0-brightgreen)](LICENSE)
[![Packagist](https://img.shields.io/badge/packagist-wiseadmin%2Fwise--operation--log-orange)](https://packagist.org/packages/wiseadmin/wise-operation-log)

---

## 特性

| 模块 | 说明 |
|------|------|
| **PHP 8 Attribute** | 声明式 `#[OperationLog]` 注解，零侵入记录操作日志 |
| **模板引擎** | `{变量名}` 占位符 + `|filter` 管道过滤，灵活组装日志内容 |
| **变量来源** | 自定义上下文 / 方法参数名 / 请求参数 / 响应数据 / 系统变量 五级匹配 |
| **类级注解** | 支持类级默认配置，方法自动继承 template / channel / conditions / recordParams / level / tags |
| **条件日志** | `conditions` 参数按响应值条件记录 |
| **敏感数据脱敏** | 字段名/通配符规则 + content 自动识别（手机号/身份证/邮箱） |
| **独立审计日志** | `AuditLog` 中间件无条件全量记录匹配请求（独立于 Attribute 与操作日志表） |
| **队列支持** | 支持 `topthink/think-queue` 异步写入，队列不可用时自动降级同步 |
| **多运行时** | Swoole 协程上下文隔离 + 请求级状态重置器（兼容 FPM / Workerman / 常驻运行时） |
| **TTL 自动清理** | 按天数 + 条数上限清理过期日志（命令行或可配置的概率自动清理） |
| **排除规则** | 按 controller / route / IP 排除操作日志；审计日志按路径通配排除 |
| **归档** | 过期日志归档到归档表 / CSV / JSONL（可选 gzip） |
| **统计与异常检测** | 趋势 / 热点 / IP 分析 / 错误率 / 频率异常 / 级别异常 / 夜间操作 / 新 IP |
| **Facade 门面** | `OperationLog::query()` / `cleanup()` / `retain()` / `stats()` 等管理能力 |
| **后台管理页面** | 操作日志列表 / 详情预览 / 数据分析（需 WiseAdmin 后台宿主） |

---

## 安装

```bash
composer require wiseadmin/wise-operation-log
```

安装完成后：

1. **配置自动加载**：通过 Composer 自动发现（`extra.think.services` / `extra.think.config`）载入服务提供者与默认配置。
2. **执行数据库迁移**（创建 `operation_log` / `operation_log_archive` / `audit_log` 三张表）：

```bash
php think migrate:run
```

> 迁移目录由 `OperationLogServiceProvider::boot()` 中的 `registerMigrations()` 注册，不会被 HTTP 请求自动执行；请确保在部署/升级时执行上述迁移命令。
>
> 如需自定义配置，执行 `php think vendor:publish` 将 `config/wise-operation-log.php` 发布到项目 `config/` 目录后修改即可。

3. **发布后台静态资源**（仅使用后台管理页面时需要）：

```bash
php think wise:vendor:publish --package=wiseadmin/wise-operation-log
```

> `public/js/operation_log.js` 会被复制到 `public/statics/plugins/wise-operation-log/js/operation_log.js`。
> 注意：ThinkPHP 自带的 `php think vendor:publish` 只发布配置文件，不复制 `public/` 静态资源。

4. **注册中间件**（按需选择，可同时使用）：

```php
// app/middleware.php 或应用级中间件（如 app/admin/middleware.php）
return [
    \wise\operationlog\middleware\AuditLog::class,     // 审计日志：无条件全量记录写请求
    \wise\operationlog\middleware\OperationLog::class, // 操作日志：按 #[OperationLog] 标注记录
];
```

> 也可在 `config/wise-operation-log.php` 中通过 `middleware.enable` 关闭操作日志中间件记录（保留上下文清理）。
> 后台管理页面路由（`/admin/operation_log/*`）由包内 `RouteRegistrar` 自动注册，鉴权由应用的 admin 级 RBAC 中间件负责，菜单由 `OperationLogMenuProvider` 声明（`php think menu:sync` 落库）。

---

## 5 分钟最小示例

```php
// app/middleware.php
return [
    \wise\operationlog\middleware\OperationLog::class,
];
```

```php
use wise\operationlog\attribute\OperationLog;
use wise\operationlog\context\LogContext;

#[OperationLog(channel: 'admin', tags: ['user'])]
class UserController
{
    #[OperationLog(template: '创建了用户{user.name}', recordParams: true)]
    public function create()
    {
        LogContext::set('user.name', '张三');
    }
}
```

```php
use wise\operationlog\facade\OperationLog as OperationLogFacade;

$result = OperationLogFacade::query(['channel' => 'admin'], 1, 20);
print_r($result);
```

---

## 快速开始

### 1. 在控制器上使用 Attribute

```php
use wise\operationlog\attribute\OperationLog;

// 类级注解：配置公共默认值（template 可省略）
#[OperationLog(channel: 'admin', tags: ['user'])]
class UserController
{
    // 自动继承 channel + tags，只需写 template
    #[OperationLog(template: '删除了用户{user.name}')]
    public function delete($id) {}

    // 继承 channel + tags，覆盖 recordParams
    #[OperationLog(template: '创建了用户{user.name}', recordParams: true)]
    public function create() {}
}
```

### 2. 在上下文中设置变量

```php
use wise\operationlog\context\LogContext;

LogContext::set('title', '我的文章标题');
LogContext::set('article', ['title' => '文章标题', 'id' => 1]);
```

### 3. 注册中间件

在全局/应用中间件配置中添加：

```php
return [
    \wise\operationlog\middleware\OperationLog::class,
    \wise\operationlog\middleware\AuditLog::class,
];
```

---

## Attribute 参数说明

| 参数 | 类型 | 默认值 | 说明 |
|------|------|--------|------|
| `template` | string | `''` | 日志模板，类级可省略，方法级必填 |
| `channel` | string | `'default'` | 日志频道 |
| `conditions` | array | `[]` | 条件日志，格式 `["字段路径" => "期望值"]`，支持 `response.` 前缀和点分路径 |
| `recordParams` | bool | `false` | 是否记录请求参数（脱敏后入库，受 `storage.max_params_size` 限制） |
| `tags` | array | `[]` | 日志标签（逗号拼接入库）；慢操作自动加 `slow`，失败操作加 `failed` |
| `level` | string | `'INFO'` | 日志级别：`DEBUG` / `INFO` / `NOTICE` / `WARNING` / `ERROR` / `CRITICAL` |

> 业务异常时，中间件会以 500 响应语义记录 `ERROR` 级别并带 `failed` 标签的失败操作日志（若方法配置了 `conditions`，仍按条件判断响应数据）。

---

## 模板语法

### 占位符

使用 `{变量名}` 格式引用变量：

```text
创建了文章：{title}
修改了用户：{user.name}
系统时间：{$sys.datetime}
```

### 变量来源优先级

1. **自定义上下文** — `LogContext::set()` 设置的变量（渲染前同样按 `sensitive.fields` 脱敏）
2. **方法参数名** — 控制器方法参数对应请求参数值
3. **请求参数** — `Request::param()` 所有参数
4. **响应数据** — `{response.code}` 引用响应中的字段
5. **系统变量** — `{$sys.datetime}` / `{$sys.duration_ms}` / `{$sys.duration_s}`

### 过滤器

使用 `|` 管道符应用过滤器：

```text
{time|date:'Y-m-d'}
{name|default:'匿名'}
{time|date:'Y-m-d'|default:'-'}
```

| 过滤器 | 用法 | 说明 |
|--------|------|------|
| `default` | `{name\|default:'匿名'}` | 变量为空（`null` 或 `''`）时使用默认值 |
| `date` | `{time\|date:'Y-m-d H:i'}` | 时间戳格式化（默认 `Y-m-d H:i:s`） |

自定义过滤器在配置文件中注册：

```php
'custom_filters' => [
    'mask' => function($val) { return substr((string)$val, 0, 3) . '***'; },
],
```

也可在代码中通过 `\wise\operationlog\template\VariableParser::registerFilter('mask', $callback)` 注册。

---

## 类级注解（默认配置）

```php
#[OperationLog(channel: 'admin', tags: ['user'])]
class UserController
{
    #[OperationLog(template: '删除了用户{user.name}')]
    public function delete() {}

    #[OperationLog(template: '创建了用户{user.name}', recordParams: true)]
    public function create() {}
}
```

合并规则：

- `template`：方法为空时继承类默认
- `channel`：方法值为 `'default'` 时继承类默认
- `conditions`：方法为空时继承类默认
- `recordParams`：方法为 `false` 时继承类默认
- `level`：方法为 `'INFO'` 且类有非 `'INFO'` 默认时继承类默认
- `tags`：合并去重（类 + 方法）

---

## 扩展字段（extra）

### 方式一：配置解析器

```php
'extra_resolver' => function() {
    return [
        'department' => session('department'),
        'request_id' => request()->header('x-request-id'),
    ];
},
```

### 方式二：监听保存前事件

```php
use wise\operationlog\event\OperationLogSavingEvent;
use think\facade\Event;

Event::listen(OperationLogSavingEvent::class, function(OperationLogSavingEvent $event) {
    $event->logData['extra'] = json_encode([
        'department' => session('department'),
        'custom'     => '任意数据',
    ]);
});
```

> 事件 `OperationLogEvent` 在日志数据组装/脱敏完成后派发；`OperationLogSavingEvent` 在实际写入存储前派发，允许修改日志数据。

---

## 日志管理（Facade）

```php
use wise\operationlog\facade\OperationLog;

// 查询日志（支持 channel/level/levels/operator_id/operator_name/content/ip/tags/start_time/end_time/slow_than）
$result = OperationLog::query(['channel' => 'admin'], 1, 20);

// 清理 30 天前的日志
$deleted = OperationLog::cleanup(30);

// 保留策略：30 天 + 最多 10 万条
$deleted = OperationLog::retain(30, 100000);

// 统计信息（total / today / channels / levels / operators）
$stats = OperationLog::stats();

// 趋势 / 热点 / IP 分析 / 错误率 / 慢操作
$trend = OperationLog::trend('2026-01-01', '2026-01-31', 'daily');
$hotspots = OperationLog::hotspots(20);
$ips = OperationLog::ipAnalysis();
$errorRate = OperationLog::errorRate('2026-01-01', '2026-01-31');
$slow = OperationLog::slowQueries(3000, 50);
```

---

## 审计日志（AuditLog 中间件）

`AuditLog` 与操作日志完全独立，直接批量写入 `audit_log` 表，记录 `action`、`target_type`、`target_id`、`result`、`category`、`method`、`path`、`params_hash`、`operator_id`、`operator_name`、`tenant_id`、`ip`、`user_agent`、`duration_ms`、`status_code`、`create_time` 共 16 个字段；未捕获异常按 500 留痕。

- 默认记录 `POST / PUT / DELETE / PATCH`，排除 `admin/login/*`、`admin/captcha/*`（`/*` 模式同时排除裸路径）。
- `params_hash` 为参数经敏感字段脱敏后的 SHA256（复用 `sensitive.fields` 并追加默认敏感键，递归处理嵌套数组）。
- 租户标识优先取会话 `tenant_id`；默认不采信客户端 `x-tenant-id` 请求头（可用 `audit.trust_request_tenant_header` 显式开启）。
- 协程环境使用协程上下文缓冲，请求结束自动落盘；非协程环境由请求级重置器/进程 shutdown 兜底落盘。

---

## 敏感数据脱敏

- `sensitive.fields` 按字段名或完整路径匹配（支持 `*` 通配符），支持策略：`replace`、`phone`、`id_card`、`email`、`bank_card`、`name`。
- 字符串与数字/布尔等标量值匹配到策略时都会脱敏（如数字型密码/令牌）。
- `sensitive.auto_detect` 对 `content` 中的手机号、身份证、邮箱自动脱敏（即使 `fields` 为空也可生效）。
- `sensitive.scope` 控制 `params / content / extra / response` 范围；模板变量池的 `context / method_params / request_params / response` 在渲染前先脱敏。
- 入库前对 `varchar` 字段按列宽截断；`content / params / extra` 等 `TEXT` 字段按 UTF-8 字节边界截断到安全上限（60000 字节）。

---

## 配置项

配置文件：`config/wise-operation-log.php`（安装后可执行 `php think vendor:publish` 发布修改）。

| 配置项 | 说明 | 默认值 |
|--------|------|--------|
| `storage.driver` | 存储驱动类名（需实现 `StorageInterface`） | `DatabaseStorage::class` |
| `storage.connection` | 数据库连接名（写入/管理/后台页面统一使用） | `''`（默认连接） |
| `storage.max_params_size` | `params` 字段最大字节数，超出截断 | `60000` |
| `operator.id_resolver` | 操作者 ID 解析闭包 | `auth_id('admin')` |
| `operator.name_resolver` | 操作者名称解析闭包 | `auth_user('admin')` 的 name/nickname/username |
| `extra_resolver` | 扩展字段解析闭包（返回数组） | `null` |
| `system_vars` | 系统内置变量闭包 | `datetime` / `duration_ms` / `duration_s` |
| `custom_filters` | 自定义模板过滤器 | `[]` |
| `cache.enable` | 是否启用 Attribute 反射缓存 | `true` |
| `cache.key_prefix` | 反射缓存键前缀 | `oplog_attr:` |
| `queue.enable` | 是否启用队列异步写入 | `false` |
| `queue.queue_name` | 队列名称 | `operation_log` |
| `buffer.max_size` | 单次请求缓冲阈值（达到后分段刷新） | `500` |
| `buffer.shutdown_save` | 操作日志是否在 shutdown 兜底写入（审计日志不受此开关影响） | `true` |
| `buffer.queue_batch` | 是否整批作为一个队列任务 | `true` |
| `middleware.enable` | 是否启用操作日志中间件记录 | `true` |
| `async_write.enable` | 是否延迟到请求结束写入 | `false` |
| `level.default` | 默认日志级别 | `'INFO'` |
| `performance.slow_threshold_ms` | 慢操作阈值（毫秒），超过加 `slow` 标签 | `3000` |
| `ttl.days` | 保留天数，`0` 表示不按天清理 | `0` |
| `ttl.max_records` | 最多保留条数，`0` 表示不限制 | `0` |
| `ttl.auto_cleanup` | 是否概率触发自动清理（请求结束/响应后执行，不阻断响应） | `false` |
| `ttl.check_interval` | 自动清理评估间隔（秒，最小 60） | `3600` |
| `archive.enable` | 是否启用归档功能 | `false` |
| `archive.trigger.command` | 是否允许 `wise:operationlog:archive` 手动归档 | `true` |
| `archive.days` | 归档 N 天前的日志 | `90` |
| `archive.target.type` | 归档目标：`table` / `csv` / `json` | `'table'` |
| `archive.target.table_name` | table 模式归档表名（不含前缀） | `'operation_log_archive'` |
| `archive.target.file_path` | csv/json 归档目录（必须位于 runtime 下） | `runtime_path('archive/operation_log')` |
| `archive.target.chunk_size` | 分块大小（范围 100~20000） | `5000` |
| `archive.after_archive.delete_source` | 归档后是否删除源数据 | `true` |
| `archive.compress` | 文件模式是否 gzip 压缩（需 zlib） | `false` |
| `sensitive.enable` | 是否启用敏感数据脱敏 | `true` |
| `sensitive.fields` | 字段脱敏规则（支持 `*` 通配符） | 见默认配置 |
| `sensitive.auto_detect` | 是否自动识别 content 中的手机号/身份证/邮箱 | `true` |
| `sensitive.scope` | 脱敏范围：`params` / `content` / `extra` / `response` | 全 `true` |
| `exclude.controllers` | 排除的控制器类（支持 `fnmatch` 通配符） | `[]` |
| `exclude.routes` | 排除的路由正则（匹配请求路径/URL；未写 `^`/`$` 时整串匹配） | `[]` |
| `exclude.ips` | 排除的 IP | `[]` |
| `audit.enabled` | 是否启用审计日志 | `true` |
| `audit.methods` | 记录的 HTTP 方法 | `['POST','PUT','DELETE','PATCH']` |
| `audit.exclude` | 排除路径（通配符 `*`） | `['admin/login/*','admin/captcha/*']` |
| `audit.params_hash` | 是否记录参数 SHA256 哈希 | `true` |
| `audit.trust_request_tenant_header` | 是否采信客户端 `x-tenant-id` 请求头 | `false` |
| `audit.buffer_size` | 缓冲区条数阈值（满后批量写入） | `200` |
| `audit.retention_days` | 审计日志保留天数（供 `clean --audit` 使用） | `1095` |
| `web.*` | 后台页面路由开关 / 中间件 / 分组前缀配置 | 见默认配置 |

---

## 命令

```bash
# 清理操作日志：保留最近 30 天
php think wise:operationlog:clean 30

# 保留 30 天 + 最多 10 万条
php think wise:operationlog:clean 30 --max=100000

# 同时清理审计日志（默认取 audit.retention_days）
php think wise:operationlog:clean 30 --audit
php think wise:operationlog:clean 30 --audit --audit-days=365

# 归档过期日志（需 archive.enable = true）
php think wise:operationlog:archive
php think wise:operationlog:archive --dry-run

# 统计报告
php think wise:operationlog:report
php think wise:operationlog:report --trend --start=2026-01-01 --end=2026-01-31
php think wise:operationlog:report --hotspots --top=20
php think wise:operationlog:report --error-rate --start=2026-01-01 --end=2026-01-31
php think wise:operationlog:report --all

# 异常检测
php think wise:operationlog:anomaly
php think wise:operationlog:anomaly --type=frequency --window=5 --threshold=3
php think wise:operationlog:anomaly --type=level --error-count=10
php think wise:operationlog:anomaly --type=offhour
php think wise:operationlog:anomaly --type=newip
```

> 归档仅支持手动命令或外部 cron 定时调用，不提供自动概率归档开关。命令失败/参数错误时返回非 0 退出码。

---

## 排除规则

在配置文件中设置排除规则，跳过不需要记录操作日志的请求：

```php
'exclude' => [
    'controllers' => ['app\controller\Debug*'],  // 支持 fnmatch 通配符
    'routes'      => ['^/api/health'],           // 正则匹配请求路径/URL（前缀示例）
    'ips'         => ['127.0.0.1'],
],
```

---

## 条件日志

```php
#[OperationLog(
    template: '删除了文章',
    conditions: ['code' => 0]  // 仅当响应 code 为 0 时记录
)]
```

支持点分路径与 `response.` 前缀：`['response.data.status' => 'success']`。

---

## 操作者信息

```php
'operator' => [
    'id_resolver'   => function() { return auth_id('admin'); },
    'name_resolver' => function() { return auth_user('admin')->name ?? 'system'; },
],
```

---

## 队列支持

```php
'queue' => [
    'enable'     => true,
    'queue_name' => 'operation_log',
],
```

需安装 `topthink/think-queue`。若队列类不存在或推送失败，自动降级为同步写入。

---

## 自定义存储

```php
use wise\operationlog\storage\StorageInterface;

class RedisStorage implements StorageInterface
{
    public function save(array $log): void { /* ... */ }

    public function batchSave(array $logs): void
    {
        foreach ($logs as $log) {
            $this->save($log);
        }
    }
}
```

```php
'storage' => [
    'driver' => \app\storage\RedisStorage::class,
],
```

> `StorageInterface` 要求实现 `save()` 与 `batchSave()`；多日志写入时统一调用 `batchSave()`。

---

## 多运行时说明

- **Swoole 协程**：`LogContext`、操作日志缓冲、审计日志缓冲均存放在协程上下文（`wise\support\runtime\Runtime::context()`），按协程隔离。
- **请求级状态重置**：包通过 `wise\support\context\RequestStateRegistry` 注册 `OperationLogStateResetter`，在请求边界落盘缓冲并清理 `LogContext`、配置/存储/解析器静态缓存。
- **FPM / Workerman**：审计日志与异步操作日志由请求级重置器及 shutdown 回调兜底落盘；Workerman 等常驻 CLI 运行时异步写入在请求结束时直接落盘，不依赖进程退出钩子。
- **自动清理**：`ttl.auto_cleanup` 触发时在协程响应后或非协程请求收尾执行，不在响应前阻塞业务。

---

## 独立使用与后台页面依赖

- 中间件、存储驱动、Facade、命令、归档与审计能力可在 ThinkPHP 8 项目中独立使用（仅需 `wise-support`）。
- 后台管理页面（`/admin/operation_log/*`）由包内控制器提供，需要应用存在 `app\admin\controller\BaseController`（未提供时 `RouteRegistrar` 跳过注册）；数据分析接口 `dashboard` 需要应用提供 `app\admin\service\LogAnalysisService`（缺失时返回错误响应而非 500）。后台页面资源需执行 `php think wise:vendor:publish` 发布。

---

## 目录结构

```text
vendor/wiseadmin/wise-operation-log/
├── composer.json
├── config/
│   └── wise-operation-log.php            # 配置文件
├── database/
│   └── migrations/                       # operation_log / operation_log_archive / audit_log 迁移
├── public/
│   └── js/operation_log.js               # 后台页面 ESM 控制器
├── view/
│   └── admin/operation_log/              # 后台列表页 / 详情页模板
└── src/
    ├── OperationLogServiceProvider.php   # 服务提供者
    ├── RouteRegistrar.php                # 后台路由注册
    ├── archive/LogArchiver.php           # 归档器
    ├── attribute/OperationLog.php        # #[OperationLog] 注解
    ├── command/                          # clean / archive / report / anomaly 命令
    ├── context/                          # LogContext + OperationLogStateResetter
    ├── controller/OperationLog.php       # 后台控制器
    ├── detector/AnomalyDetector.php      # 异常检测
    ├── event/                            # OperationLogEvent / OperationLogSavingEvent
    ├── facade/OperationLog.php           # Facade
    ├── listener/OperationLogListener.php # 事件监听 / 缓冲写入 / 队列消费
    ├── manage/LogManager.php             # 查询/清理/保留/统计
    ├── menu/OperationLogMenuProvider.php # 后台菜单声明
    ├── middleware/                       # OperationLog / AuditLog 中间件
    ├── model/OperationLogModel.php       # 操作日志模型
    ├── sensitive/SensitiveDataMasker.php # 敏感数据脱敏
    ├── storage/                          # StorageInterface / DatabaseStorage
    ├── template/VariableParser.php       # 模板解析
    └── traits/DotPathTrait.php           # 点分路径取值
```

---

## 依赖关系

- **必需**：`php >= 8.1`、`topthink/framework ^8.0`、`wiseadmin/wise-support 1.0.*`
- **可选**：`topthink/think-queue ^3.0`（队列异步写入）、`topthink/think-migration ^3.0`（数据库迁移）
- **迁移**：由 `registerMigrations()` 注册迁移目录，安装/升级后执行 `php think migrate:run`

## 许可证

Apache License 2.0（见 `LICENSE`）
