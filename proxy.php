<?php
/**
 * NextChat 静态版 —— 可选 PHP 中转脚本（单文件，无需数据库）
 *
 * 作用：静态页面无法直接跨域调用 OpenAI 等接口（浏览器 CORS 拦截），
 *      部分地区还会被墙。把本文件放到虚拟主机，即可作为同源中转。
 *
 * 关键点：API Key 完全由前端用户在「设置」里填写，本脚本只是原样转发
 *        Authorization / api-key 请求头，不保存、不写死任何 Key。
 *
 * 用法（二选一），把下面这个「根地址」填到 NextChat「设置 → 接口地址」：
 *   1) PATH_INFO 风格：  https://你的域名/proxy.php/openai
 *   2) 查询参数风格：    https://你的域名/proxy.php?u=openai
 *      程序会自动在末尾拼接 /v1/chat/completions 等路径，
 *      所以地址里不要再自己加 /v1，否则会变成 /v1/v1/...
 *
 * 支持的上游（可在 $UPSTREAMS 里增删）：
 *   openai | anthropic | google | deepseek | moonshot | qwen | glm | siliconflow
 *   xai | baidu | tencent | bytedance | iflytek | 302 | openrouter
 *
 * 安全提示：
 *   - 建议在虚拟主机控制面板给 proxy.php 加访问控制（如仅允许自己域名、
 *     或加 Basic Auth / 自定义 Token 校验），否则会变成公开中转。
 *   - 本文件不记录请求内容，也不会输出 Key。
 */

// ============================ 可修改配置 ============================

/** 上游地址白名单：key => base URL */
$UPSTREAMS = [
    'openai'       => 'https://api.openai.com',
    'anthropic'    => 'https://api.anthropic.com',
    'google'       => 'https://generativelanguage.googleapis.com',
    'deepseek'     => 'https://api.deepseek.com',
    'moonshot'     => 'https://api.moonshot.cn',
    'qwen'         => 'https://dashscope.aliyuncs.com/compatible-mode',
    'glm'          => 'https://open.bigmodel.cn/api/paas',
    'siliconflow'  => 'https://api.siliconflow.cn',
    'xai'          => 'https://api.x.ai',
    'baidu'        => 'https://aip.baidubce.com',
    'tencent'      => 'https://api.hunyuan.cloud.tencent.com',
    'bytedance'    => 'https://ark.cn-beijing.volces.com/api',
    'iflytek'      => 'https://spark-api-open.xf-yun.com',
    '302'          => 'https://api.302.ai',
    'openrouter'   => 'https://openrouter.ai/api',
];

/**
 * 可选：留空表示完全使用前端传来的 Key（推荐）。
 * 如果你想让中转统一使用某个 Key，可在这里填写（此时前端 Key 可留空）。
 */
$FORCE_API_KEY = '';

/** 是否允许 ?u=https://... 直连任意地址（false = 只允许白名单，更安全） */
$ALLOW_FULL_URL = false;

/** 连接超时（秒）与总超时（秒，0 = 不限制，流式建议 0） */
$CONNECT_TIMEOUT = 15;
$TIMEOUT = 0;

/** 请求体大小上限（字节），0 = 不限制 */
$MAX_BODY_BYTES = 8 * 1024 * 1024;

// ============================ 以下无需修改 ============================

@ini_set('zlib.output_compression', '0');
@ini_set('implicit_flush', '1');
if (function_exists('set_time_limit')) {
    @set_time_limit(0);
}
while (ob_get_level() > 0) {
    @ob_end_clean();
}

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: *');
header('X-Accel-Buffering: no');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/** 解析目标地址 */
function proxy_target(array $upstreams, bool $allowFullUrl): array
{
    $u = isset($_GET['u']) ? trim((string) $_GET['u']) : '';
    if ($u === '' && isset($_SERVER['PATH_INFO'])) {
        $u = ltrim((string) $_SERVER['PATH_INFO'], '/');
    }
    $u = preg_replace('#^/+#', '', $u);
    if ($u === '') {
        return ['', 'missing target'];
    }

    // 允许完整 URL
    if (preg_match('#^https?://#i', $u)) {
        if (!$allowFullUrl) {
            return ['', 'full url disabled'];
        }
        return [$u, ''];
    }

    $key = strtolower(strtok($u, '/') ?: '');
    $rest = substr($u, strlen($key));
    if (!isset($upstreams[$key])) {
        return ['', 'unknown upstream: ' . $key];
    }
    $base = rtrim($upstreams[$key], '/');
    return [$base . '/' . ltrim($rest, '/'), ''];
}

/** 只转发必要的请求头 */
function proxy_request_headers(string $forceKey): array
{
    $map = [
        'authorization'     => 'Authorization',
        'api-key'           => 'api-key',
        'x-api-key'         => 'x-api-key',
        'anthropic-version' => 'anthropic-version',
        'anthropic-beta'    => 'anthropic-beta',
        'openai-beta'       => 'OpenAI-Beta',
        'openai-organization' => 'OpenAI-Organization',
        'accept'            => 'Accept',
        'content-type'      => 'Content-Type',
    ];
    $headers = [];
    foreach ($map as $serverKey => $name) {
        $val = $_SERVER['HTTP_' . strtoupper(str_replace('-', '_', $serverKey))] ?? null;
        if ($val === null && strcasecmp($serverKey, 'content-type') === 0) {
            $val = $_SERVER['CONTENT_TYPE'] ?? null;
        }
        if ($val !== null && $val !== '') {
            $headers[] = $name . ': ' . $val;
        }
    }
    if ($forceKey !== '') {
        $replaced = false;
        foreach ($headers as $i => $h) {
            if (stripos($h, 'Authorization:') === 0) {
                $headers[$i] = 'Authorization: Bearer ' . $forceKey;
                $replaced = true;
            }
        }
        if (!$replaced) {
            $headers[] = 'Authorization: Bearer ' . $forceKey;
        }
    }
    return $headers;
}

[$target, $err] = proxy_target($UPSTREAMS, $ALLOW_FULL_URL);

if ($target === '') {
    header('Content-Type: application/json; charset=utf-8');
    if ($err === 'missing target') {
        http_response_code(200);
        echo json_encode(
            [
                'ok' => true,
                'service' => 'nextchat-static-proxy',
                'usage' => 'GET /proxy.php?u={upstream}/{path}  或  /proxy.php/{upstream}/{path}',
                'upstreams' => array_keys($UPSTREAMS),
                'example' => '/proxy.php/openai/v1/chat/completions',
            ],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    } else {
        http_response_code(400);
        echo json_encode(['error' => ['message' => $err]], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$body = file_get_contents('php://input');
if ($MAX_BODY_BYTES > 0 && strlen((string) $body) > $MAX_BODY_BYTES) {
    http_response_code(413);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => ['message' => 'request body too large']]);
    exit;
}

$ch = curl_init($target);
curl_setopt_array($ch, [
    CURLOPT_CUSTOMREQUEST  => $_SERVER['REQUEST_METHOD'] ?: 'POST',
    CURLOPT_RETURNTRANSFER => false,
    CURLOPT_HEADER         => false,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS      => 3,
    CURLOPT_CONNECTTIMEOUT => $CONNECT_TIMEOUT,
    CURLOPT_TIMEOUT        => $TIMEOUT,
    CURLOPT_HTTPHEADER     => proxy_request_headers($FORCE_API_KEY),
    CURLOPT_ENCODING       => '',
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS | CURLPROTO_HTTP,
]);

if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'HEAD') {
    curl_setopt($ch, CURLOPT_POSTFIELDS, (string) $body);
}

/** 转发响应状态码与关键响应头 */
curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($ch, $line) {
    $len = strlen($line);
    $parts = explode(':', $line, 2);
    if (count($parts) === 2) {
        $name = trim($parts[0]);
        $value = trim($parts[1]);
        $forward = [
            'content-type', 'cache-control', 'x-request-id', 'openai-processing-ms',
            'retry-after', 'x-ratelimit-remaining-requests', 'x-ratelimit-remaining-tokens',
        ];
        if (in_array(strtolower($name), $forward, true)) {
            header($name . ': ' . $value);
        }
    } elseif (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
        http_response_code((int) $m[1]);
    }
    return $len;
});

/** 流式输出：每收到一段就立刻推给浏览器（SSE 必需） */
curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, $data) {
    echo $data;
    if (function_exists('fastcgi_finish_request') === false) {
        @flush();
    }
    return strlen($data);
});

curl_exec($ch);
$errno = curl_errno($ch);
if ($errno) {
    $msg = curl_error($ch);
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(502);
    }
    echo json_encode(
        ['error' => ['message' => 'proxy error: ' . $msg, 'code' => $errno]],
        JSON_UNESCAPED_UNICODE
    );
}
curl_close($ch);
