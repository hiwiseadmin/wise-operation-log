<?php
declare(strict_types=1);
namespace wise\operationlog;


use wise\support\traits\RegistersMigrations;

use wise\operationlog\command\Anomaly;
use wise\operationlog\command\Archive;
use wise\operationlog\command\Clean;
use wise\operationlog\command\Report;
use wise\operationlog\event\OperationLogEvent;
use wise\operationlog\facade\OperationLog as OperationLogFacade;
use wise\operationlog\listener\OperationLogListener;
use wise\operationlog\manage\LogManager;
use wise\operationlog\middleware\AuditLog;
use wise\support\traits\ServiceTrait;

/**
 * 操作日志服务注册
 *
 * - register(): 合并配置、容器绑定与命令注册
 * - boot(): 迁移与路由注册、菜单声明、事件监听、请求级重置器、shutdown 兜底与 TTL 自动清理
 */
class OperationLogServiceProvider extends \think\Service
{

    use \wise\support\traits\RegistersMigrations;
    use ServiceTrait;

    /**
     * shutdown 兜底是否已注册
     *
     * 注意：该标记按进程生效（FPM 每请求重置；Swoole worker 常驻则只注册一次，
     * 此时兜底回调在 worker 退出时才执行）。协程内的兜底写入由各中间件的
     * Runtime::defer() 负责，不依赖本标记。
     */
    private static bool $shutdownRegistered = false;
    
    public function register(): void
    {
        $this->mergeConfig('wise-operation-log');

        $this->app->bind(LogManager::class, function () {
            return new LogManager();
        });
        $this->app->bind(OperationLogFacade::class, LogManager::class);

        $this->commands([
            Clean::class,
            Archive::class,
            Report::class,
            Anomaly::class,
        ]);
    }

    public function boot(): void
    {
        $this->registerMigrations();

        RouteRegistrar::register();

        $this->registerAdminMenu();

        $this->registerRequestStateResetter();

        $this->app->event->listen(
            OperationLogEvent::class,
            OperationLogListener::class
        );

        $this->registerShutdownFlush();

        $this->autoCleanup();
    }

    /**
     * 注册请求级状态重置器
     *
     * 注册动作必须在 boot（worker 级）执行一次；优先级 250（晚于基础/配置层）。
     */
    private function registerRequestStateResetter(): void
    {
        if (!class_exists(\wise\support\context\RequestStateRegistry::class)) {
            return;
        }

        try {
            \wise\support\context\RequestStateRegistry::register(
                'wise-operation-log',
                \wise\operationlog\context\OperationLogStateResetter::class,
                250
            );
        } catch (\Throwable $e) {
            trace('OperationLog state resetter register failed: ' . $e->getMessage(), 'error');
        }
    }

    /**
     * 注册 shutdown 兜底写入
     *
     * 当请求没有经过中间件时（如异常提前终止 / FPM 进程退出），
     * 此兜底回调确保缓冲区中的日志仍能被写入。
     * 审计日志兜底独立于操作日志 buffer.shutdown_save 开关。
     */
    private function registerShutdownFlush(): void
    {
        if (self::$shutdownRegistered) {
            return;
        }
        self::$shutdownRegistered = true;

        register_shutdown_function(function () {
            try {
                if ((bool) config('wise-operation-log.buffer.shutdown_save', true)) {
                    $buffer = OperationLogListener::getBuffer();
                    if (!empty($buffer)) {
                        OperationLogListener::flush();
                    }
                }
            } catch (\Throwable $e) {
                trace('OperationLog shutdown save failed: ' . $e->getMessage(), 'error');
            }

            try {
                $auditBuffer = AuditLog::getBuffer();
                if (!empty($auditBuffer)) {
                    AuditLog::flush();
                }
            } catch (\Throwable $e) {
                trace('AuditLog shutdown save failed: ' . $e->getMessage(), 'error');
            }
        });
    }

    private function autoCleanup(): void
    {
        static $lastCheckedAt = 0;

        $interval = max(60, (int) config('wise-operation-log.ttl.check_interval', 3600));
        if ($lastCheckedAt > 0 && time() - $lastCheckedAt < $interval) {
            return;
        }
        $lastCheckedAt = time();

        $ttlConfig = config('wise-operation-log.ttl', []);
        $autoCleanup = $ttlConfig['auto_cleanup'] ?? false;
        $days = (int) ($ttlConfig['days'] ?? 0);

        if (!$autoCleanup || $days <= 0) {
            return;
        }

        if (rand(1, 100) !== 1) {
            return;
        }

        $maxRecords = (int) ($ttlConfig['max_records'] ?? 0);
        $run = static function () use ($days, $maxRecords): void {
            try {
                $manager = app(LogManager::class);
                $deleted = $manager->retain($days, $maxRecords);
                if ($deleted > 0) {
                    trace(sprintf('OperationLog auto-cleanup: deleted %d records (retain %d days)', $deleted, $days), 'info');
                }
            } catch (\Throwable $e) {
                trace('OperationLog auto-cleanup failed: ' . $e->getMessage(), 'error');
            }
        };

        if (\wise\support\runtime\Runtime::inCoroutine()) {
            \wise\support\runtime\Runtime::defer($run);
        } else {
            register_shutdown_function($run);
        }
    }

    /**
     * 声明后台「操作日志」菜单（ExtPoints::MENU_ITEM）
     *
     * 菜单在包内 OperationLogMenuProvider 声明，由应用的菜单同步服务
     * 幂等落库并自动派生权限。
     * 落库执行：`php think menu:sync`（声明变化时后台也会懒同步）。
     */
    private function registerAdminMenu(): void
    {
        if (!defined('WISEADMIN')) {
            return;
        }

        if (!interface_exists(\wise\support\contracts\MenuItemProvider::class)
            || !class_exists(\wise\support\ExtPoint::class)
            || !class_exists(\wise\support\ExtPoints::class)) {
            return;
        }

        try {
            \wise\support\ExtPoint::register(
                \wise\support\ExtPoints::MENU_ITEM,
                'wise-operation-log',
                \wise\operationlog\menu\OperationLogMenuProvider::class
            );
        } catch (\Throwable $e) {
            trace('OperationLog menu register failed: ' . $e->getMessage(), 'error');
        }
    }
}
