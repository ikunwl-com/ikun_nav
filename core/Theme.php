<?php
/**
 * 主题系统 - 扫描/加载/渲染主题
 * 主题目录：templates/主题名/
 * 每个主题包含：index.php, category.php, site.php, search.php, submit.php, theme.json
 */
class Theme
{
    /** 主题根目录 */
    private static string $baseDir = __DIR__ . '/../templates';

    /** 当前主题名 */
    private static ?string $currentTheme = null;

    /** 当前渲染的模板变量（供 partial 继承） */
    private static array $currentVars = [];

    /** 最近一次切换主题时的模块导入结果（供后台提示用），未发生导入时为 null */
    private static ?array $lastModuleImport = null;

    /** 获取当前主题名 */
    public static function current(): string
    {
        if (self::$currentTheme === null) {
            $settings = new SettingsModel();
            $theme    = $settings->get('current_theme', 'default');
            if (!self::exists($theme)) {
                $theme = 'default';
            }
            self::$currentTheme = $theme;
        }
        return self::$currentTheme;
    }

    /** 设置当前主题（切换成功后自动导入主题自带的模块声明，见 modules.json） */
    public static function set(string $name): bool
    {
        if (!self::exists($name)) {
            return false;
        }
        $settings = new SettingsModel();
        $settings->set('current_theme', $name);
        self::$currentTheme = $name;

        // 主题自带的默认模块（templates/{主题}/modules.json）在切换时自动导入，
        // 已存在的 ident 不会被覆盖，站长手工调整过的模块不会被主题覆盖掉。
        if (class_exists('ModuleModel')) {
            try {
                $result = ModuleModel::importFromTheme($name);
                self::$lastModuleImport = $result;
            } catch (Throwable $e) {
                self::$lastModuleImport = ['imported' => 0, 'skipped' => 0, 'total' => 0, 'errors' => [$e->getMessage()]];
            }
        }
        return true;
    }

    /** 获取最近一次主题切换的模块导入结果 */
    public static function lastModuleImport(): ?array
    {
        return self::$lastModuleImport;
    }

    /** 扫描所有可用主题 */
    public static function scan(): array
    {
        $themes = [];
        $dir    = self::$baseDir;
        if (!is_dir($dir)) {
            return $themes;
        }

        foreach (new DirectoryIterator($dir) as $item) {
            if ($item->isDir() && !$item->isDot()) {
                $name = $item->getBasename();
                $info = self::getInfo($name);
                $themes[$name] = $info;
            }
        }
        ksort($themes);
        return $themes;
    }

    /** 获取主题信息 */
    public static function getInfo(string $name): array
    {
        $dir    = self::$baseDir . '/' . $name;
        $jsonFile = $dir . '/theme.json';
        $info     = [
            'name'        => $name,
            'title'       => $name,
            'version'     => '1.0',
            'author'      => '未知作者',
            'description' => '',
            'preview'     => '',
            'screenshot'  => '',
            'files'       => [],
        ];

        if (file_exists($jsonFile)) {
            $json = @json_decode(file_get_contents($jsonFile), true);
            if (is_array($json)) {
                $info = array_merge($info, $json);
            }
        }

        // 检查模板文件是否存在
        $tplFiles = ['index.php', 'category.php', 'site.php', 'search.php', 'submit.php'];
        foreach ($tplFiles as $f) {
            $path = $dir . '/' . $f;
            $info['files'][$f] = file_exists($path);
        }
        // 主题截图
        $screenshot = $dir . '/screenshot.png';
        if (file_exists($screenshot)) {
            $info['screenshot'] = 'templates/' . $name . '/screenshot.png';
        }

        return $info;
    }

    /** 判断主题是否存在 */
    public static function exists(string $name): bool
    {
        return is_dir(self::$baseDir . '/' . $name) &&
               file_exists(self::$baseDir . '/' . $name . '/index.php');
    }

    /** 加载模板文件 */
    public static function render(string $template, array $vars = []): void
    {
        $theme = self::current();
        $path  = self::$baseDir . '/' . $theme . '/' . $template . '.php';

        if (!file_exists($path)) {
            // 回退到 default 主题
            $defaultPath = self::$baseDir . '/default/' . $template . '.php';
            if (file_exists($defaultPath)) {
                $path = $defaultPath;
            } else {
                http_response_code(500);
                echo '模板文件不存在: ' . Security::e($template);
                exit;
            }
        }

        // 缓存变量供 partial() 继承
        self::$currentVars = $vars;

        // 将数据变量注入模板作用域
        extract($vars, EXTR_SKIP);
        require $path;
    }

    /**
     * 渲染插件自带的模板（插件不用再把模板塞进主题目录）
     *
     * 查找顺序（先主题后插件，站长永远能覆写作者的默认外观）：
     *   1. templates/{当前主题}/plugins/{插件名}/{模板}.php
     *   2. templates/default/plugins/{插件名}/{模板}.php     （当前主题不是 default 时）
     *   3. templates/{当前主题}/{模板}.php                   （老约定：主题根目录，兼容既有主题）
     *   4. plugins/{插件名}/templates/{模板}.php             （插件自带，作者写在这里）
     * 都没有就 500。
     *
     * 以前只有 render()，而它只认 templates/ 目录 —— 第三方作者想出一个页面，
     * 只能把 HTML 塞进 PHP 里 echo，或者让用户把模板文件拷进主题目录，两条路都违背
     * 「作者只在自己目录里写代码」。这个方法把模板的归属还给插件。
     *
     * @param string $plugin   插件目录名（小写字母/数字/连字符，会做白名单校验防路径穿越）
     * @param string $template 模板名（不含 .php，仅允许小写字母/数字/下划线）
     * @param array  $vars     注入模板作用域的变量
     */
    public static function renderPlugin(string $plugin, string $template, array $vars = []): void
    {
        // 白名单校验：插件名与模板名都来自代码调用，但仍然不允许出现 / . 等路径字符，
        // 避免出现 ../ 之类的路径穿越
        if (!preg_match('/^[a-z0-9][a-z0-9\-]*$/', $plugin)) {
            http_response_code(500);
            echo '插件名不合法: ' . Security::e($plugin);
            exit;
        }
        if (!preg_match('/^[a-z0-9_]+$/', $template)) {
            http_response_code(500);
            echo '模板名不合法: ' . Security::e($template);
            exit;
        }

        $theme = self::current();
        $candidates = [self::$baseDir . '/' . $theme . '/plugins/' . $plugin . '/' . $template . '.php'];
        if ($theme !== 'default') {
            $candidates[] = self::$baseDir . '/default/plugins/' . $plugin . '/' . $template . '.php';
        }
        // 老约定：模板直接放在主题根目录（既有主题可能已经这么放了，保留兼容）
        $candidates[] = self::$baseDir . '/' . $theme . '/' . $template . '.php';
        // 插件自带
        $candidates[] = __DIR__ . '/../plugins/' . $plugin . '/templates/' . $template . '.php';

        $path = null;
        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                $path = $candidate;
                break;
            }
        }

        if ($path === null) {
            http_response_code(500);
            echo '插件模板文件不存在: ' . Security::e($plugin . '/' . $template);
            exit;
        }

        // 与 render() 保持一致：变量同时供 partial() 继承
        self::$currentVars = $vars;

        extract($vars, EXTR_SKIP);
        require $path;
    }

    /** 模板中安全输出 */
    public static function e($value): string
    {
        return Security::e($value);
    }

    /** 模板中安全输出属性 */
    public static function eAttr($value): string
    {
        return Security::eAttr($value);
    }

    /** 模板中安全 URL */
    public static function url(string $type, array $params = []): string
    {
        return Rewrite::url($type, $params);
    }

    /** 获取主题文件路径 */
    public static function path(string $template): string
    {
        return self::$baseDir . '/' . self::current() . '/' . $template . '.php';
    }

    /** 获取主题资源目录（CSS/JS/图片） */
    public static function asset(string $file): string
    {
        $rel  = '/templates/' . self::current() . '/' . $file;
        $path = self::$baseDir . '/' . self::current() . '/' . $file;
        // 带上文件修改时间做版本号：改完 CSS/JS 上传后浏览器不会继续吃旧缓存
        if (is_file($path)) {
            $rel .= '?v=' . filemtime($path);
        }
        return $rel;
    }

    /** 加载模板片段（layout partial），如 header/footer */
    public static function partial(string $name, array $vars = []): void
    {
        $theme = self::current();
        $path  = self::$baseDir . '/' . $theme . '/' . $name . '.php';

        if (!file_exists($path)) {
            // 回退到 default 主题
            $defaultPath = self::$baseDir . '/default/' . $name . '.php';
            if (file_exists($defaultPath)) {
                $path = $defaultPath;
            } else {
                return; // 片段可选，不存在则静默跳过
            }
        }

        // 合并渲染时传入的变量 + partial() 显式传入的变量（显式优先）
        $allVars = array_merge(self::$currentVars, $vars);
        extract($allVars, EXTR_SKIP);
        include $path;
    }

    // ========== 主题配置（与插件配置同存储层：settings 表） ==========
    // 存储 key 前缀：theme_{主题名}_，例如当前主题为 default 时
    // Theme::config('logo') 对应 settings 表中的 theme_default_logo

    /**
     * 获取当前主题的配置值
     * @param string $key 配置键（不带前缀）
     * @param mixed $default 默认值
     */
    public static function config(string $key, $default = null)
    {
        $settings = new SettingsModel();
        return $settings->get('theme_' . self::current() . '_' . $key, $default);
    }

    /**
     * 批量保存当前主题的配置
     * @param array $data 原始键 => 值的关联数组（自动加主题前缀）
     */
    public static function setConfig(array $data): void
    {
        $settings = new SettingsModel();
        $prefixed = [];
        $prefix   = 'theme_' . self::current() . '_';
        foreach ($data as $key => $value) {
            $prefixed[$prefix . $key] = (string)$value;
        }
        $settings->setMany($prefixed);
    }

    /**
     * 判断主题是否自带后台设置页（存在 templates/{主题名}/admin.php）
     * 存在时后台「主题管理」卡片会显示「设置」入口
     */
    public static function hasSettingsPage(string $name): bool
    {
        return is_file(self::$baseDir . '/' . $name . '/admin.php');
    }

    /**
     * 卸载主题：删除主题目录及该主题的配置项
     *
     * 安全约束：
     *   1. 不能卸载 default 主题（系统保底）
     *   2. 不能卸载当前正在使用的主题
     *   3. 目录必须在 templates/ 之内（realpath 前缀比对）
     *   4. 目录里必须有 theme.json（确认是主题目录）
     *
     * @param string $name 主题目录名
     * @return array ['success' => bool, 'message' => string, 'deleted_dir' => bool, 'cleared_config' => int]
     */
    public static function uninstall(string $name): array
    {
        // 白名单先行：否则 default/、./default，或 Windows 上的 DEFAULT 都能绕过下面的保护删掉默认/当前主题
        if (!preg_match('/^[a-z0-9_-]+$/', $name)) {
            return ['success' => false, 'message' => '主题名不合法'];
        }
        if ($name === 'default') {
            return ['success' => false, 'message' => 'default 是系统默认主题，不允许卸载'];
        }
        if (strcasecmp($name, self::current()) === 0) {
            return ['success' => false, 'message' => '正在使用中的主题无法卸载，请先切换到其他主题'];
        }
        if (!self::exists($name)) {
            return ['success' => false, 'message' => '主题不存在'];
        }

        $dir = self::$baseDir . '/' . $name;
        $realDir  = realpath($dir);
        $realBase = realpath(self::$baseDir);
        if ($realDir === false || $realBase === false
            || strpos($realDir . DIRECTORY_SEPARATOR, $realBase . DIRECTORY_SEPARATOR) !== 0
            || !is_file($realDir . '/theme.json')) {
            return ['success' => false, 'message' => '路径校验未通过，拒绝删除'];
        }

        // 递归删除主题目录
        $deleted = self::removeDirRecursive($realDir);

        // 清除该主题的配置项（theme_{name}_*）
        $cleared = 0;
        try {
            $settings = new SettingsModel();
            $settingsTbl = Database::table('settings');
            $pattern = 'theme_' . addcslashes($name, '\\_%') . '\\_%';
            $rows = Database::query(
                "SELECT setting_key FROM {$settingsTbl} WHERE setting_key LIKE ?",
                [$pattern]
            );
            foreach ($rows as $row) {
                $settings->delete($row['setting_key']);
                $cleared++;
            }
        } catch (Throwable $e) {
            if (class_exists('Logger')) {
                Logger::log('plugin_error', "卸载主题清配置失败: {$name} - " . $e->getMessage());
            }
        }

        return [
            'success'       => $deleted,
            'message'       => $deleted ? "主题「{$name}」已卸载" . ($cleared > 0 ? "，清除 {$cleared} 项配置" : '') : '主题目录删除失败',
            'deleted_dir'   => $deleted,
            'cleared_config' => $cleared,
        ];
    }

    /** 递归删除目录（不跟随符号链接） */
    private static function removeDirRecursive(string $dir): bool
    {
        if (!is_dir($dir)) {
            return false;
        }
        $ok = true;
        $items = @scandir($dir);
        if ($items === false) {
            return false;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_link($path)) {
                $ok = @unlink($path) && $ok;
            } elseif (is_dir($path)) {
                $ok = self::removeDirRecursive($path) && $ok;
            } else {
                $ok = @unlink($path) && $ok;
            }
        }
        return @rmdir($dir) && $ok;
    }
}
