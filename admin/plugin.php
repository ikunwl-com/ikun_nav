<?php
/**
 * 插件后台管理页面统一分发器
 * 通过 ?p=插件名 参数分发到对应插件的 admin.php
 *
 * 示例：/admin/plugin.php?p=article  → 加载 plugins/article/admin.php
 *       /admin/plugin.php?p=wormhole → 加载 plugins/wormhole/admin.php
 */
require_once __DIR__ . '/bootstrap.php';

$pluginName = $_GET['p'] ?? '';

// 校验插件名
if (empty($pluginName) || !preg_match('/^[a-z0-9\-]+$/', $pluginName)) {
    redirect('/admin/plugins.php?err=' . urlencode('无效的插件名称'));
}

// 校验插件是否已启用
if (!Plugin::isEnabled($pluginName)) {
    redirect('/admin/plugins.php?err=' . urlencode('插件未启用或不存在'));
}

// 校验插件是否有后台管理页面
$adminFile = __DIR__ . '/../plugins/' . $pluginName . '/admin.php';
// 安全：realpath 校验确保路径不逃出 plugins 目录
$realPath = realpath($adminFile);
$pluginsDir = realpath(__DIR__ . '/../plugins');
if (!$realPath || !$pluginsDir || strpos($realPath, $pluginsDir) !== 0) {
    redirect('/admin/plugins.php?err=' . urlencode('插件路径非法'));
}
if (!file_exists($adminFile)) {
    redirect('/admin/plugins.php?err=' . urlencode('该插件没有后台管理页面'));
}

$info = Plugin::getInfo($pluginName);
$pageTitle = $info['title'] ?? '插件管理';
$currentPage = $pluginName;

// ========== 执行顺序：先让插件处理请求，再渲染页头 ==========
// 插件 admin.php 的标准写法是「文件顶部处理 POST（保存后 redirect 回本页）→ 下面输出 HTML」，
// 而本分发器负责给它套上统一的页头页脚。如果按字面顺序先 adminHeader() 再 include，
// 插件里的 redirect() 就会在页面已输出之后调用 header()，触发
// "Cannot modify header information - headers already sent"：跳转失效 + 脚本立刻 exit，
// 用户看到的是「页面渲染一半卡住」（数据其实已经存进去了）。
//
// 解决办法：先用输出缓冲把插件整段执行的结果接住 —— 缓冲期间响应头还没真正发出，
// header() 依旧可用。于是：
//   · 插件在处理 POST 时 redirect() → 缓冲内容被丢弃、跳转正常生效（redirect() 会自己清缓冲）；
//   · 正常渲染 → 拿到的缓冲内容放到页头之后输出，页面结构不变。
ob_start();
require_once $adminFile;
$pluginContent = ob_get_clean();

adminHeader($pageTitle);
echo $pluginContent;
adminFooter();
