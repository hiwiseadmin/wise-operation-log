<?php
declare(strict_types=1);

namespace wise\operationlog\tests\Unit;

use wise\operationlog\context\LogContext;
use wise\operationlog\context\OperationLogStateResetter;
use wise\operationlog\middleware\AuditLog;
use wise\operationlog\tests\TestCase;

/**
 * 请求级状态重置器单元测试
 */
class OperationLogStateResetterTest extends TestCase
{
    public function testResetFlushesAuditBufferAndClearsContext(): void
    {
        $this->mergeConfig(['audit' => ['enabled' => true, 'methods' => ['POST'], 'exclude' => []]]);
        \think\facade\Db::name('audit_log')->where('id', '>', 0)->delete();

        $middleware = new AuditLog();
        $request = $this->makeRequest('http://localhost/admin/user/delete', 'POST', ['id' => 1], [], '', ['pathinfo' => 'admin/user/delete']);
        $middleware->handle($request, fn () => $this->makeResponse());

        $this->assertNotEmpty(AuditLog::getBuffer());

        LogContext::set('k', 'v');

        (new OperationLogStateResetter())->resetRequestState();

        $this->assertSame([], AuditLog::getBuffer());
        $this->assertSame([], LogContext::all());
        $this->assertSame(1, \think\facade\Db::name('audit_log')->count());
    }

    public function testResetIsIdempotent(): void
    {
        LogContext::set('a', 1);
        $resetter = new OperationLogStateResetter();
        $resetter->resetRequestState();
        $resetter->resetRequestState();

        $this->assertSame([], LogContext::all());
    }
}
