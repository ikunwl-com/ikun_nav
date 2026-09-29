<?php
/**
 * Vditor 编辑器插件 - 图片上传接口（管理后台专用）
 *
 * 仅允许已登录的后台管理员调用（请求携带后台会话 Cookie，同源上传）。
 * 请求格式：POST multipart，字段名 "file"（单张或多张，多张同字段同请求）
 * 返回格式：Vditor 原生上传标准 JSON
 *   {
 *     "msg": "",
 *     "code": 0,
 *     "data": {
 *       "errFiles": [],
 *       "succMap": { "原文件名.jpg": "/uploads/vditor/xxx.jpg" }
 *     }
 *   }
 * 全部失败时 code=1；部分失败时 errFiles 列出失败文件名（仍 code=0）。
 * 前端不再自定义 success 回调，由 Vditor 按当前编辑模式自行插入图片，
 * 从而保证 wysiwyg/ir/sv 三种模式下上传结果一致且进入撤销栈。
 */

// 开启输出缓冲，防止任何前置输出污染 JSON
ob_start();
error_reporting(0);
ini_set('display_errors', '0');

// 独立访问时加载核心引导（session、插件、数据库）
if (!defined('APP_VERSION')) {
    $corePath = realpath(__DIR__ . '/../../core/bootstrap.php');
    if ($corePath && file_exists($corePath)) {
        require_once $corePath;
    } else {
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        ob_end_clean();
        echo json_encode([
            'msg'  => '核心未加载',
            'code' => 1,
            'data' => ['errFiles' => [], 'succMap' => (object)[]],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

/** 输出 JSON 并结束请求 */
$send = static function (array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    ob_end_clean();
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
};

// 鉴权：上传来源是后台文章编辑页，必须已登录管理员
if (empty($_SESSION['admin_id'])) {
    $send([
        'msg'  => '未登录或会话已过期，请重新登录后台后再上传',
        'code' => 1,
        'data' => ['errFiles' => [], 'succMap' => (object)[]],
    ], 401);
}

// 仅接受 POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $send([
        'msg'  => '只允许 POST 请求',
        'code' => 1,
        'data' => ['errFiles' => [], 'succMap' => (object)[]],
    ], 405);
}

// 调试日志：仅 APP_DEBUG 开启时写入文件，不输出到响应，避免生产环境落盘
function uploadDebug(string $msg): void
{
    if (!defined('APP_DEBUG') || !APP_DEBUG) {
        return;
    }
    $logFile = __DIR__ . '/upload_debug.log';
    file_put_contents($logFile, '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
}

uploadDebug('=== Upload Start ===');

// 上传配置
$allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'];
$allowedExts  = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];
$maxSize      = 5 * 1024 * 1024; // 5MB
$uploadDir    = dirname(__DIR__, 2) . '/uploads/vditor/';
$uploadUrl    = '/uploads/vditor/';

// 确保上传目录存在
if (!is_dir($uploadDir)) {
    if (!@mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        $send([
            'msg'  => '上传目录创建失败，请检查站点目录写入权限',
            'code' => 1,
            'data' => ['errFiles' => [], 'succMap' => (object)[]],
        ], 500);
    }
}

if (empty($_FILES)) {
    $send([
        'msg'  => '没有接收到文件',
        'code' => 1,
        'data' => ['errFiles' => [], 'succMap' => (object)[]],
    ]);
}

/**
 * 处理单个文件：成功返回可访问 URL，失败返回 null
 */
function handleUpload(array $file, string $uploadDir, string $uploadUrl,
                      array $allowedTypes, array $allowedExts, int $maxSize): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        uploadDebug('Upload error code: ' . ($file['error'] ?? 'n/a'));
        return null;
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        uploadDebug('Not an uploaded file');
        return null;
    }

    // 扩展名白名单
    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExts, true)) {
        uploadDebug('Extension rejected: ' . $ext);
        return null;
    }

    // MIME 校验（finfo 可用时；服务端 MIME 以 finfo 实测为准，不信任客户端声明）
    if (class_exists('finfo')) {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        uploadDebug('MIME type: ' . $mime);
        if (!in_array($mime, $allowedTypes, true)) {
            uploadDebug('MIME rejected: ' . $mime);
            return null;
        }
    }

    // 大小校验
    if ($file['size'] > $maxSize) {
        uploadDebug('Size rejected: ' . $file['size']);
        return null;
    }

    // 生成唯一文件名
    $filename = date('Ymd') . '_' . uniqid() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $savePath = $uploadDir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $savePath)) {
        uploadDebug('move_uploaded_file failed');
        return null;
    }

    // SVG 消毒：移除脚本、事件属性与危险协议，防止存储型 XSS
    if ($ext === 'svg') {
        $content = @file_get_contents($savePath);
        if ($content !== false) {
            $content = preg_replace('/<\s*script\b[^>]*>.*?<\s*\/\s*script\s*>/is', '', $content);
            $content = preg_replace('/<\s*script\b[^>]*\/?\s*>/i', '', $content);
            $content = preg_replace('/\bon\w+\s*=\s*"[^"]*"/i', '', $content);
            $content = preg_replace('/\bon\w+\s*=\s*\'[^\']*\'/i', '', $content);
            $content = preg_replace('/\bon\w+\s*=\s*[^\s>]+/i', '', $content);
            $content = preg_replace('/(href|xlink:href)\s*=\s*["\']?\s*(javascript|vbscript)\s*:/i', '$1="#"', $content);
            @file_put_contents($savePath, $content);
        }
    }

    return $uploadUrl . $filename;
}

// 收集文件：Vditor 多文件上传时对同一字段名 file 逐文件 append，PHP 收为同名数组
$files = [];
foreach (['file', 'file[]'] as $field) {
    if (!isset($_FILES[$field])) {
        continue;
    }
    $input = $_FILES[$field];
    if (is_array($input['name'])) {
        $count = count($input['name']);
        for ($i = 0; $i < $count; $i++) {
            $files[] = [
                'name'     => $input['name'][$i],
                'type'     => $input['type'][$i],
                'tmp_name' => $input['tmp_name'][$i],
                'error'    => $input['error'][$i],
                'size'     => $input['size'][$i],
            ];
        }
    } else {
        $files[] = $input;
    }
    break;
}

if (empty($files)) {
    $send([
        'msg'  => '没有接收到文件',
        'code' => 1,
        'data' => ['errFiles' => [], 'succMap' => (object)[]],
    ]);
}

uploadDebug('Files count: ' . count($files));

// 处理：succMap 以「原文件名 => URL」返回（Vditor 原生上传回调格式）
$succMap  = [];
$errFiles = [];
foreach ($files as $f) {
    $url = handleUpload($f, $uploadDir, $uploadUrl, $allowedTypes, $allowedExts, $maxSize);
    if ($url) {
        // 同名文件不覆盖 map 键，追加序号保证每个成功文件都有对应 URL
        $key = $f['name'];
        $n   = 1;
        while (isset($succMap[$key])) {
            $key = $f['name'] . '(' . ($n++) . ')';
        }
        $succMap[$key] = $url;
    } else {
        $errFiles[] = $f['name'];
    }
}

uploadDebug('Success: ' . count($succMap) . ' / Failed: ' . count($errFiles));

// 全部失败
if (empty($succMap)) {
    $send([
        'msg'  => '上传失败' . (empty($errFiles) ? '' : '：' . implode(', ', $errFiles)),
        'code' => 1,
        'data' => ['errFiles' => $errFiles, 'succMap' => (object)[]],
    ]);
}

// 编辑已有文章时（携带 article_id），立即建立附件关联：
// 这样「上传后又从正文删除」的图片也会留下记录，下次保存时可被级联清理；
// 新建文章无 ID，由 ArticleModel::create 保存时按正文扫描关联。
$articleId = (int)($_POST['article_id'] ?? 0);
if ($articleId > 0) {
    try {
        $full = Database::table('article_attachments');
        $exists = Database::queryOne(
            "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
            [$full]
        );
        if ($exists) {
            foreach ($succMap as $url) {
                $filePath = $uploadDir . basename($url);
                $fileSize = file_exists($filePath) ? filesize($filePath) : 0;
                $fileType = pathinfo($url, PATHINFO_EXTENSION);
                Database::execute(
                    "INSERT INTO {$full} (article_id, file_path, file_type, file_size) VALUES (?, ?, ?, ?)",
                    [$articleId, $url, $fileType, $fileSize]
                );
            }
            uploadDebug('Attachments linked for article ' . $articleId);
        }
    } catch (Throwable $e) {
        uploadDebug('Attach error: ' . $e->getMessage());
    }
}

// 成功（允许部分失败，errFiles 供前端提示）
$send([
    'msg'  => '',
    'code' => 0,
    'data' => ['errFiles' => $errFiles, 'succMap' => $succMap],
]);
