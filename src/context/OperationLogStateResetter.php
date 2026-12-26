<?php

declare(strict_types=1);

namespace wise\operationlog\context;

use wise\operationlog\listener\OperationLogListener;
use wise\operationlog\middleware\AuditLog;
use wise\operationlog\middleware\OperationLog as OperationLogMiddleware;
use wise\operationlog\template\VariableParser;
use wise\support\contracts\RequestStateResetterInterface;

/**
 * 操作日志请求级状态重置器
 *
 * 负责在请求边界（Swoole 每请求开始前 / FPM 与 Workerman 的 HttpEnd）
 * 落盘并清理请求级静态状态：
 * - AuditLog 非协程静态缓冲
 * - OperationLogListener 静态缓冲与存储实例
 * - LogContext 静态上下文
 * - OperationLog 配置缓存与 VariableParser 实例缓存
 */
class OperationLogStateResetter implements RequestStateResetterInterface
{
    public function resetRequestState(): void
    {
        try {
            AuditLog::flush();
        } catch (\Throwable) {
        }

        try {
            if (!empty(OperationLogListener::getBuffer())) {
                OperationLogListener::flush();
            }
        } catch (\Throwable) {
        }

        LogContext::clear();
        OperationLogMiddleware::resetConfig();
        OperationLogListener::resetStorage();
        OperationLogListener::resetConfig();
        VariableParser::resetConfigLoaded();
    }
}
