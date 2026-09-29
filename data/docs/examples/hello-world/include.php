<?php
/**
 * Hello World 示例插件 - 主文件
 *
 * 这是给第三方作者抄的最小骨架。整个插件只做 4 件事，全部靠「注册」完成，
 * 从始至终没有一行代码需要写进 core/：
 *   1. 注册自己的伪静态路由（后台「伪静态设置」里自动出现，停用即消失）
 *   2. 自己认领页面渲染（用插件自带的模板，不用往主题目录里塞文件）
 *   3. 声明自己的配置项（启用时自动写入默认值）
 *   4. 往 sitemap 和页脚贡献自己的内容
 *
 * 安装：把整个 hello-world 目录复制到 plugins/ 下，后台启用即可。
 */

if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Direct access denied');
}

// 只在插件启用时注册。Plugin::init() 不会加载未启用插件的 include.php，
// 但保留这个判断是个好习惯：万一以后有人直接 include 本文件也不会误注册。
if (Plugin::isEnabled('hello-world')) {

    // ---- 1. 注册路由 ----------------------------------------------------
    // key 建议加插件名前缀，避免和其他插件撞车。
    // 注册完，后台「基础设置 → 伪静态设置」里会自动出现这一条，站长可自定义 URL 格式。
    Plugin::addFilter('rewrite_routes', function (array $routes): array {
        $routes['hello_world'] = [
            'format' => 'hello/',
            'page'   => 'hello_world',   // 渲染时靠这个值认领
            'label'  => '示例页',
            'group'  => 'Hello World',
        ];
        // 带参数的路由示例：/hello/42/
        $routes['hello_world_detail'] = [
            'format'       => 'hello/{%id%}/',
            'page'         => 'hello_world_detail',
            'label'        => '示例详情页',
            'placeholders' => '{%id%} = 数字ID',
            'group'        => 'Hello World',
        ];
        return $routes;
    });

    // ---- 2. 自己认领渲染 ------------------------------------------------
    // 核心 dispatch 的 switch 里没有 hello_world 这个 case，会走到 route_dispatch。
    // 我们在这里认领，返回 true 表示已处理；返回 null 则核心继续找别人，都没人认领才 404。
    Plugin::addFilter('route_dispatch', function ($handled, $route) {
        if ($handled) {
            return $handled;   // 已经被别的插件处理了，别抢
        }

        switch ((string)($route['page'] ?? '')) {
            case 'hello_world':
                Theme::renderPlugin('hello-world', 'hello', [
                    'message' => Plugin::config('hello-world', 'message', '你好，世界！'),
                ]);
                return true;

            case 'hello_world_detail':
                $id = (int)($route['id'] ?? 0);
                if ($id <= 0) {
                    // 插件统一的错误出口：别自己手写 http_response_code + Theme::render，
                    // 否则和核心的错误页表现不一致
                    Route::abort(404, '缺少有效的 ID');
                    return true;
                }
                Theme::renderPlugin('hello-world', 'hello', [
                    'message' => '你访问的是第 ' . $id . ' 号页面',
                ]);
                return true;
        }

        return null;   // 不是我们的页面
    });

    // ---- 3. 往 sitemap 贡献自己的页面 -----------------------------------
    // 插件一停用，这条 URL 自动从 sitemap 里消失，核心不需要知道我们是谁。
    Plugin::addFilter('sitemap_urls', function (array $urls): array {
        $urls[] = [
            'loc'        => SitemapModel::absoluteUrl(Rewrite::url('hello_world')),
            'lastmod'    => date('Y-m-d'),
            'changefreq' => 'monthly',
            'priority'   => 0.3,
        ];
        return $urls;
    });

    // ---- 4. 往前台页脚加一个入口 ----------------------------------------
    Plugin::registerHook('footer_nav', function () {
        echo '<span class="sep">|</span>';
        echo '<a href="' . Theme::eAttr(Rewrite::url('hello_world')) . '" class="secondary">示例页</a>';
    });
}
