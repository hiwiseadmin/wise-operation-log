<?php
declare(strict_types=1);

namespace wise\operationlog\controller;

use app\common\controller\traits\CrudTrait;
use think\facade\View;
use wise\operationlog\model\OperationLogModel;

/**
 * 操作日志 — 后台管理（包内控制器）
 *
 * 由包内 RouteRegistrar 以 `/admin/operation_log/*` 落地，
 * 菜单见 wise\operationlog\menu\OperationLogMenuProvider。
 *
 * 视图归属：控制器继承后台基类控制器，initialize() 中激活 'wise-operation-log'
 * 视图 scope，使显式模板名 `admin/operation_log/index` 兜底到本包 view/ 目录；
 * 应用视图目录放同名文件可覆盖包内视图。
 *
 * 前端 ESM 模块随包发布：`../plugins/wise-operation-log/js/operation_log`
 * （源文件为本包 `public/js/operation_log.js`，由 `wise:vendor:publish` 复制到
 * 应用的 `public/statics/plugins/wise-operation-log/`）。
 */
class OperationLog extends \app\admin\controller\BaseController
{
    use CrudTrait;

    /** 视图 scope（视图驱动据此把相对模板名兜底到本包 view/ 目录） */
    protected const VIEW_SCOPE = 'wise-operation-log';

    protected function getModel(): \think\Model
    {
        return new OperationLogModel();
    }

    protected function initialize()
    {
        parent::initialize();

        try {
            if (defined('WISEADMIN')) {
                \app\common\view\ViewScope::activate(self::VIEW_SCOPE);
            } else {
                $this->request->view_scope = self::VIEW_SCOPE;
            }
        } catch (\Throwable $e) {
        }
    }

    /**
     * 首页
     * @return string
     */
    public function index()
    {
        $wsconfig = View::__get('wsconfig');
        View::assign('wsconfig', array_merge(
            is_array($wsconfig) ? $wsconfig : [],
            ['js' => '../plugins/wise-operation-log/js/operation_log']
        ));

        return $this->fetch('admin/operation_log/index');
    }

    /**
     * 日志列表
     */
    public function getList()
    {
        $this->buildQueryParams([]);
        $operatorName = $this->request->param('operator_name');
        $content      = $this->request->param('content');
        $channel      = $this->request->param('channel');
        $level        = $this->request->param('level');
        $dateRange    = $this->request->param('date_range');

        $query = OperationLogModel::createFromConfig()->order('id', 'desc');

        $escapeLike = static fn(string $value): string => str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);

        if ($operatorName) {
            $query->where('operator_name', 'like', '%' . $escapeLike((string) $operatorName) . '%');
        }

        if ($content) {
            $query->where('content', 'like', '%' . $escapeLike((string) $content) . '%');
        }

        if ($channel) {
            $query->where('channel', $channel);
        }

        if ($level) {
            $query->where('level', $level);
        }

        if ($dateRange) {
            $range = explode(' - ', (string) $dateRange, 2);
            if (count($range) === 2 && $range[0] !== '' && $range[1] !== '') {
                $query->whereBetweenTime('create_time', $range[0], $range[1]);
            }
        }

        $list = $query->paginate(['list_rows' => $this->pagesize, 'page' => $this->page])->toArray();

        return $this->success('success', $this->formatPaginate($list));
    }

    /**
     * 操作日志预览页面
     * @return mixed
     */
    public function preview()
    {
        $id = $this->request->param('id/d', 0);

        $operationLog = OperationLogModel::createFromConfig()->findOrEmpty($id);
        if ($operationLog->isEmpty()) {
            return $this->error('操作日志不存在');
        }

        return $this->assign([
            'operationLog' => $operationLog,
        ])->fetch('admin/operation_log/preview');
    }

    /**
     * 数据分析仪表板
     */
    public function dashboard()
    {
        if (!class_exists(\app\admin\service\LogAnalysisService::class)) {
            return $this->error('数据分析服务不可用');
        }

        try {
            $analysisService = new \app\admin\service\LogAnalysisService();

            $data = [
                'login_stats'     => $analysisService->getLoginStats(7),
                'operation_stats' => $analysisService->getOperationStats(7),
                'api_performance' => $analysisService->getApiPerformance(7),
                'security_risks'  => $analysisService->securityRiskDetection(),
                'system_health'   => $analysisService->getSystemHealth(),
            ];
        } catch (\Throwable $e) {
            trace('OperationLog dashboard failed: ' . $e->getMessage(), 'error');
            return $this->error('数据分析服务异常');
        }

        return json([
            'code' => 0,
            'data' => $data,
            'msg'  => 'success',
        ]);
    }

    /**
     * 清理日志
     */
    public function clearLog()
    {
        $days = (int) $this->request->param('days/d', 30);

        if ($days <= 0 || $days > 36500) {
            return $this->error('保留天数必须为 1~36500 之间的正整数');
        }

        $deleted = app(\wise\operationlog\manage\LogManager::class)->cleanup($days);

        return $this->success("日志清理成功，删除 {$deleted} 条");
    }
}
