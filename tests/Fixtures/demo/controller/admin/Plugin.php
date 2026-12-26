<?php
declare(strict_types=1);

namespace acme\demo\controller\admin;

/**
 * 测试用「包命名空间控制器」Fixture：模拟以库包形式提供的后台控制器
 * `acme\demo\controller\admin\Plugin`。
 *
 * 包控制器的路由为 FQCN `acme\demo\controller\admin\Plugin@index`，框架 Callback 调度会把
 * 命名空间前缀 `acme/demo` 塞进 Request::layer()、把 `admin/Plugin` 塞进 controller()。
 * 用于验证 resolveControllerClass 能据 layer 拼回完整 FQCN（否则日志静默丢失）。
 */
class Plugin
{
}
