# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

## [1.0.4] - 2026-12-26

### 修复
- 修复条数保留策略失效导致 `max_records` 不生效、执行清理时删除几乎全表操作日志的问题（数据丢失）。
- 模板变量池 `context` 与 `params_hash` 纳入递归脱敏，避免敏感字段明文写入日志；脱敏器支持标量值，且 `sensitive.fields` 为空时仍执行自动识别。
- 后台列表/预览遵循 `storage.connection` 配置，配置页不再丢失已 assign 的配置；异常路径现在也会记录失败操作日志。
- `DatabaseStorage` 对 `content` / `params` / `extra` 按 UTF-8 字节长度截断，`max_params_size` 默认调整为 60000，避免严格模式下超长 TEXT 静默丢日志。
- 常驻运行时（Swoole / Workerman / CLI）新增请求级状态重置与 shutdown 兜底，审计缓冲与异步写入按请求边界落盘；移除后台无接口的删除按钮。
- 归档器处理非法 UTF-8 与相对路径，批量写入失败仅降级失败批次并限制重试缓冲上限；趋势统计兼容 SQLite / PostgreSQL / MySQL，LIKE 查询显式转义；CLI 命令错误场景返回非零退出码。

## [1.0.3] - 2026-11-25

### Added
- 新增审计日志清理命令、归档压缩/分块与手动触发开关、新 IP 异常检测。

### Changed
- 默认开启响应脱敏与敏感字段自动识别；新增 `audit.trust_request_tenant_header`（默认 false）。

### Fixed
- 修复字段长度不一致导致批量写入失败、缓冲区写入失败丢日志、ONLY_FULL_GROUP_BY 查询报错等问题。
- 修复夜间操作误判、归档路径校验、CSV 公式注入、LIKE 通配符未转义等安全问题。
- 租户归属不再采信客户端请求头；未捕获异常与监听器异常不再导致审计缺失或业务中断。
- Swoole 协程下缓冲区隔离并改用 `defer` 写入；包命名空间控制器现可正确记录操作日志与目标类型。

## [1.0.1] - 2024-01-01

- Initial release

[1.0.1]: https://github.com/hiwiseadmin/wise-operation-log/releases/tag/v1.0.1

[1.0.3]: https://github.com/hiwiseadmin/wise-operation-log/releases/tag/v1.0.3

[Unreleased]: https://github.com/hiwiseadmin/wise-operation-log/compare/v1.0.4...HEAD
[1.0.4]: https://github.com/hiwiseadmin/wise-operation-log/releases/tag/v1.0.4
