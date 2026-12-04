<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

$url = isset($_GET['url']) ? $_GET['url'] : '';

// ============ 首页 UI（heredoc，绝不会有 BOM / 混合模式问题） ============
if ($url === '') {
    echo <<<HTML
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>PHP Download Proxy</title>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>D</text></svg>">
<style>
:root{--bg:#f5f7fa;--card:#fff;--text:#1f2937;--muted:#6b7280;--border:#e5e7eb;--primary:#2563eb;--hover:#1d4ed8;--ring:rgba(37,99,235,.15);--shadow:0 10px 30px rgba(0,0,0,.08)}
@media(prefers-color-scheme:dark){:root{--bg:#0f172a;--card:#1e293b;--text:#e2e8f0;--muted:#94a3b8;--border:#334155;--primary:#3b82f6;--hover:#2563eb;--ring:rgba(59,130,246,.25);--shadow:0 10px 30px rgba(0,0,0,.4)}}
*{box-sizing:border-box}html,body{height:100%}
body{margin:0;display:flex;align-items:center;justify-content:center;padding:20px;background:var(--bg);color:var(--text);font:15px/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif;-webkit-font-smoothing:antialiased}
.card{width:100%;max-width:660px;background:var(--card);border:1px solid var(--border);border-radius:18px;padding:40px;box-shadow:var(--shadow)}
.brand{display:flex;align-items:center;gap:14px;margin-bottom:10px}
.brand-icon{width:44px;height:44px;border-radius:12px;background:linear-gradient(135deg,var(--primary),#8b5cf6);color:#fff;display:flex;align-items:center;justify-content:center;font-size:22px;font-weight:700}
h1{margin:0;font-size:22px;font-weight:600}
.subtitle{margin:0 0 28px;color:var(--muted);font-size:14px}
form{display:flex;gap:10px}
input[type=text]{flex:1;min-width:0;padding:14px 16px;border:1px solid var(--border);border-radius:11px;background:var(--bg);color:var(--text);font-size:15px;outline:none;transition:border-color .15s,box-shadow .15s}
input[type=text]::placeholder{color:var(--muted);opacity:.8}
input[type=text]:focus{border-color:var(--primary);box-shadow:0 0 0 3px var(--ring)}
button{padding:14px 26px;border:none;border-radius:11px;background:var(--primary);color:#fff;font-size:15px;font-weight:500;cursor:pointer;transition:background .15s;white-space:nowrap}
button:hover{background:var(--hover)}
.quick{display:flex;flex-wrap:wrap;gap:8px;margin-top:16px;align-items:center}
.quick span{font-size:13px;color:var(--muted);margin-right:4px}
.quick a{padding:6px 12px;font-size:13px;border-radius:20px;background:var(--bg);border:1px solid var(--border);color:var(--text);text-decoration:none;transition:border-color .15s,color .15s}
.quick a:hover{border-color:var(--primary);color:var(--primary)}
.features{display:grid;grid-template-columns:repeat(2,1fr);gap:16px;margin-top:32px;padding-top:26px;border-top:1px solid var(--border)}
.feature{font-size:13px;color:var(--muted)}
.feature strong{display:block;color:var(--text);font-weight:500;margin-bottom:3px;font-size:14px}
@media(max-width:540px){.card{padding:26px}form{flex-direction:column}button{width:100%}.features{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="card">
  <div class="brand"><div class="brand-icon">D</div><h1>PHP Download Proxy</h1></div>
  <p class="subtitle">代理下载页面与文件，页面链接自动转为绝对路径</p>
  <form method="get" action="">
    <input type="text" name="url" placeholder="https://example.com/download/page" required autofocus autocomplete="off" spellcheck="false">
    <button type="submit">前往</button>
  </form>
  <div class="quick">
    <span>试试：</span>
    <a href="?url=https%3A%2F%2Fexample.com%2F">example.com</a>
    <a href="?url=https%3A%2F%2Fhttpbin.org%2Fhtml">httpbin</a>
    <a href="?url=https%3A%2F%2Fhttpbin.org%2Fimage%2Fpng">图片</a>
    <a href="?url=https%3A%2F%2Fgithub.com%2Fgit%2Fgit%2Farchive%2Frefs%2Fheads%2Fmaster.zip">下载示例</a>
  </div>
  <div class="features">
    <div class="feature"><strong>页面代理</strong>HTML 链接自动转绝对路径</div>
    <div class="feature"><strong>文件下载</strong>流式传输，不占内存</div>
    <div class="feature"><strong>断点续传</strong>完整支持 Range 请求</div>
    <div class="feature"><strong>中文文件名</strong>Content-Disposition 原样透传</div>
  </div>
</div>
</body>
</html>
HTML;
    exit;
}

// ============ 代理逻辑（PHP 5.4+ 兼容，不用 ??、不用箭头函数） ============
if (!preg_match('#^https?://#i', $url)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Invalid URL');
}

$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';

while (ob_get_level() > 0) { @ob_end_clean(); }
@ini_set('zlib.output_compression', '0');

// 请求头转发
$skip = array('host', 'connection', 'content-length', 'transfer-encoding', 'accept-encoding');
$fwd  = array();
foreach (req_headers() as $k => $v) {
    $lk = strtolower($k);
    if (in_array($lk, $skip, true)) continue;
    if ($lk === 'referer') {
        $pu = parse_url($v);
        if (!empty($pu['query'])) {
            parse_str($pu['query'], $q);
            if (!empty($q['url'])) $v = $q['url'];
        }
    }
    $fwd[] = "$k: $v";
}

$respHeaders = array();
$isHtml      = false;
$headersSent = false;
$buffer      = '';
$lastCode    = 0;

$ch = curl_init($url);
curl_setopt_array($ch, array(
    CURLOPT_CUSTOMREQUEST  => $method,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS      => 5,
    CURLOPT_TIMEOUT        => 600,
    CURLOPT_CONNECTTIMEOUT => 15,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_HTTPHEADER     => $fwd,
    CURLOPT_ENCODING       => '',
    CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$respHeaders, &$isHtml, &$lastCode) {
        $t = trim($line);
        if ($t === '') return strlen($line);
        if (stripos($t, 'HTTP/') === 0) {
            if (preg_match('#^HTTP/\S+\s+(\d+)#', $t, $m)) $lastCode = (int)$m[1];
            $respHeaders = array();
            $isHtml = false;
            return strlen($line);
        }
        if (stripos($t, 'content-type:') === 0 && stripos($t, 'text/html') !== false) $isHtml = true;
        $respHeaders[] = $t;
        return strlen($line);
    },
    CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$isHtml, &$buffer, &$headersSent, &$respHeaders, &$lastCode) {
        if (!$headersSent) {
            if ($lastCode >= 300 && $lastCode < 400) {
                $buffer = '';
                return strlen($chunk);
            }
            send_headers($lastCode ? $lastCode : 502, $respHeaders);
            $headersSent = true;
        }
        if ($isHtml) {
            $buffer .= $chunk;
        } else {
            echo $chunk;
            flush();
        }
        return strlen($chunk);
    },
));

if (!in_array($method, array('GET', 'HEAD'), true)) {
    curl_setopt($ch, CURLOPT_POSTFIELDS, file_get_contents('php://input'));
}

$ok  = curl_exec($ch);
$err = curl_error($ch);
curl_close($ch);

if (!$ok) {
    if (!$headersSent) {
        http_response_code(502);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'cURL: ' . $err;
    }
    exit;
}

if (!$headersSent) send_headers($lastCode ? $lastCode : 502, $respHeaders);

if ($isHtml && $buffer !== '' && $method !== 'HEAD') {
    echo rewrite_html($buffer, $url);
}


// ==================== 辅助函数 ====================

function req_headers()
{
    if (function_exists('getallheaders')) {
        $h = getallheaders();
        if (is_array($h)) return $h;
    }
    $h = array();
    foreach ($_SERVER as $k => $v) {
        if (strpos($k, 'HTTP_') === 0) {
            $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($k, 5)))));
            $h[$name] = $v;
        }
    }
    return $h;
}

function send_headers($status, $headers)
{
    http_response_code($status);
    $hasEncoding = false;
    foreach ($headers as $h) {
        if (stripos($h, 'content-encoding:') === 0) {
            $v = strtolower(trim(substr($h, strpos($h, ':') + 1)));
            if ($v !== '' && $v !== 'identity') { $hasEncoding = true; break; }
        }
    }
    $strip = array('connection', 'keep-alive', 'transfer-encoding', 'content-encoding', 'te', 'trailer', 'upgrade');
    if ($hasEncoding) $strip[] = 'content-length';
    foreach ($headers as $h) {
        $name = strtolower(strtok($h, ':'));
        if (!in_array($name, $strip, true)) header($h, false);
    }
}

function rewrite_html($html, $baseUrl)
{
    $html = preg_replace_callback(
        '#\bsrcset\s*=\s*(["\'])([^"\']*)\1#i',
        function ($m) use ($baseUrl) {
            $out = array();
            foreach (array_map('trim', explode(',', $m[2])) as $item) {
                if ($item === '') continue;
                $p = preg_split('/\s+/', $item, 2);
                $out[] = htmlspecialchars(resolve_url($baseUrl, $p[0]), ENT_QUOTES)
                       . (isset($p[1]) ? ' ' . $p[1] : '');
            }
            return 'srcset=' . $m[1] . implode(', ', $out) . $m[1];
        },
        $html
    );

    $html = preg_replace_callback(
        '#\b(href|src|action)\s*=\s*(["\'])([^"\']*)\2#i',
        function ($m) use ($baseUrl) {
            return $m[1] . '=' . $m[2]
                 . htmlspecialchars(resolve_url($baseUrl, $m[3]), ENT_QUOTES)
                 . $m[2];
        },
        $html
    );

    return $html;
}

function resolve_url($base, $rel)
{
    $rel = trim($rel);
    if ($rel === '' || $rel[0] === '#') return $rel;
    if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $rel)) return $rel;
    if (substr($rel, 0, 2) === '//') {
        $s = parse_url($base, PHP_URL_SCHEME);
        return ($s ? $s : 'http') . ':' . $rel;
    }

    $frag = '';
    if (($i = strpos($rel, '#')) !== false) { $frag = substr($rel, $i); $rel = substr($rel, 0, $i); }
    $query = '';
    if (($i = strpos($rel, '?')) !== false) { $query = substr($rel, $i); $rel = substr($rel, 0, $i); }

    $b        = parse_url($base);
    $scheme   = isset($b['scheme']) ? $b['scheme'] : 'http';
    $host     = isset($b['host'])   ? $b['host']   : '';
    $port     = isset($b['port'])   ? ':' . $b['port'] : '';
    $basePath = isset($b['path'])   ? $b['path']   : '/';

    if ($rel === '') return "$scheme://$host$port$basePath$query$frag";
    if ($rel[0] === '/') return "$scheme://$host$port$rel$query$frag";

    $dir  = substr($basePath, 0, strrpos($basePath, '/') + 1);
    if ($dir === false || $dir === '') $dir = '/';
    $path = $dir . $rel;
    $parts = array();
    foreach (explode('/', $path) as $seg) {
        if ($seg === '' || $seg === '.') continue;
        if ($seg === '..') { array_pop($parts); continue; }
        $parts[] = $seg;
    }
    $norm = '/' . implode('/', $parts);
    if (substr($path, -1) === '/') $norm .= '/';

    return "$scheme://$host$port$norm$query$frag";
}